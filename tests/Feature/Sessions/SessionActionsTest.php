<?php

use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Actions\Sessions\FindLastPerformances;
use App\Actions\Sessions\LogWorkoutSession;
use App\Actions\Sessions\ParseLoad;
use App\Actions\Sessions\SuggestWorkout;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDifficulty;
use App\Enums\SessionStatus;
use App\Enums\Weekday;
use App\Models\Program;
use App\Models\SessionItemLog;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00');
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create());
    $this->student = Student::factory()->ownedBy($this->owner)->create();
});

afterEach(fn () => Carbon::setTestNow());

function trainingProgram(Student $student, string $startsOn = '2026-09-01'): Program
{
    return app(CreateProgram::class)->handle($student, ['name' => 'Hipertrofia', 'startsOn' => $startsOn, 'validity' => 'days', 'days' => 60]);
}

/**
 * Logs a session in which every given exercise was done with the given load.
 *
 * @param  array<string, ?float>  $loads  exercise key => kg
 */
function logSession(Student $student, string $on, array $loads, ?Workout $workout = null): WorkoutSession
{
    return app(LogWorkoutSession::class)->handle(test()->owner, $student, $workout, [
        'performedOn' => $on,
        'status' => 'done',
        'items' => collect($loads)->map(fn (?float $kg, string $key) => [
            'workoutItemId' => null, 'exerciseKey' => $key, 'exerciseName' => $key,
            'done' => $kg !== null, 'sets' => 3, 'reps' => '10', 'loadKg' => $kg,
        ])->values()->all(),
    ]);
}

describe('rules', function () {
    it('reads a plain number of kilograms from a planned load', function (?string $load, ?float $kg) {
        expect(ParseLoad::kilograms($load))->toBe($kg);
    })->with([
        ['20kg', 20.0],
        ['22,5 kg', 22.5],
        ['17.5', 17.5],
        ['12 quilos', 12.0],
        ['RPE 8', null],
        ['peso corporal', null],
        ['2x10kg', null],
        ['', null],
        [null, null],
    ]);

    it('derives the session status from the exercises done', function (int $done, int $total, SessionStatus $status) {
        expect(SessionStatus::fromCounts($done, $total))->toBe($status);
    })->with([
        [5, 5, SessionStatus::Done],
        [3, 5, SessionStatus::Partial],
        [0, 5, SessionStatus::Skipped],
        [0, 0, SessionStatus::Done],
    ]);

    it('formats kilograms without trailing zeros or thousands separators', function () {
        expect(SessionItemLog::formatKilograms('22.50'))->toBe('22.5')
            ->and(SessionItemLog::formatKilograms(20.0))->toBe('20')
            ->and(SessionItemLog::formatKilograms(1250.0))->toBe('1250');

        app()->setLocale('pt_BR');

        expect(SessionItemLog::formatKilograms('22.50'))->toBe('22,5')
            ->and(ParseLoad::kilograms(SessionItemLog::formatKilograms(1250.75)))->toBe(1250.75);
    });

    it('summarizes what was done', function () {
        $item = new SessionItemLog(['done' => true, 'sets_done' => 3, 'reps_done' => '8-10', 'load_kg' => 40]);

        expect($item->summary())->toBe('3 × 8-10 · 40 kg')
            ->and((new SessionItemLog(['done' => true, 'sets_done' => 4]))->summary())->toBe('4 sets')
            ->and((new SessionItemLog(['done' => false, 'sets_done' => 3]))->summary())->toBe('');
    });
});

describe('logging', function () {
    it('records the session with a snapshot of each exercise', function () {
        $workout = app(AddWorkout::class)->handle(trainingProgram($this->student), 'Superiores');
        $item = app(AddWorkoutItem::class)->handle($workout, app(ExerciseCatalog::class)->find('api:lat-pulldown'));

        $session = app(LogWorkoutSession::class)->handle($this->owner, $this->student, $workout, [
            'performedOn' => '2026-09-28',
            'status' => 'partial',
            'difficulty' => 4,
            'feedback' => 'Dor leve no ombro',
            'items' => [
                ['workoutItemId' => $item->id, 'exerciseKey' => 'api:lat-pulldown', 'exerciseName' => 'Puxar para baixo', 'done' => true, 'sets' => 3, 'reps' => '10', 'loadKg' => 35.5],
                ['workoutItemId' => null, 'exerciseKey' => 'api:barbell-squat', 'exerciseName' => 'Agachamento com barra', 'done' => false, 'sets' => 4, 'reps' => '8', 'loadKg' => 60.0],
            ],
        ]);

        expect($session->workout_label)->toBe('Superiores')
            ->and($session->status)->toBe(SessionStatus::Partial)
            ->and($session->difficulty)->toBe(SessionDifficulty::Hard)
            ->and($session->logged_by)->toBe($this->owner->id);

        [$done, $skipped] = $session->items()->get()->all();

        expect($done->exercise_name)->toBe('Puxar para baixo')
            ->and($done->load_kg)->toBe('35.50')
            ->and($skipped->position)->toBe(1)
            ->and($skipped->sets_done)->toBeNull()
            ->and($skipped->load_kg)->toBeNull();
    });

    it('keeps the feedback encrypted at rest and out of the activity log', function () {
        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, [
            'performedOn' => '2026-09-28', 'status' => 'done', 'feedback' => 'Dor leve no ombro', 'items' => [],
        ]);

        $stored = DB::table('workout_sessions')->value('feedback');
        $activity = Activity::query()->where('event', 'session_logged')->firstOrFail();

        expect($stored)->not->toContain('ombro')
            ->and(Crypt::decryptString($stored))->toBe('Dor leve no ombro')
            ->and($activity->getProperty('workout'))->toBe('Free workout')
            ->and($activity->getProperty('status'))->toBe('done')
            ->and(json_encode($activity->properties))->not->toContain('ombro');
    });

    it('marks the linked appointment as done', function () {
        $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-28 07:00'), 60)->first();

        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, [
            'performedOn' => '2026-09-28', 'status' => 'done', 'items' => [],
        ], $appointment);

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Done)
            ->and($appointment->session?->performed_on->toDateString())->toBe('2026-09-28');
    });
});

describe('history', function () {
    it('finds the last load lifted per exercise, ignoring skipped ones and other students', function () {
        logSession($this->student, '2026-09-20', ['api:lat-pulldown' => 30.0, 'api:barbell-squat' => 50.0]);
        logSession($this->student, '2026-09-24', ['api:lat-pulldown' => 32.5, 'api:barbell-squat' => null]);
        logSession(Student::factory()->ownedBy($this->owner)->create(), '2026-09-27', ['api:lat-pulldown' => 80.0]);

        $last = app(FindLastPerformances::class)->handle($this->student, ['api:lat-pulldown', 'api:barbell-squat', 'api:leg-extensions']);

        expect($last->keys()->sort()->values()->all())->toBe(['api:barbell-squat', 'api:lat-pulldown'])
            ->and($last['api:lat-pulldown']->load_kg)->toBe('32.50')
            ->and($last['api:lat-pulldown']->session->performed_on->toDateString())->toBe('2026-09-24')
            ->and($last['api:barbell-squat']->load_kg)->toBe('50.00');
    });

    it('suggests the workout after the last one logged, wrapping around', function () {
        $program = trainingProgram($this->student);
        [$a, $b, $c] = collect(['A', 'B', 'C'])->map(fn (string $name) => app(AddWorkout::class)->handle($program, $name))->all();

        expect(app(SuggestWorkout::class)->handle($program)->is($a))->toBeTrue();

        logSession($this->student, '2026-09-21', [], $a);
        expect(app(SuggestWorkout::class)->handle($program)->is($b))->toBeTrue();

        logSession($this->student, '2026-09-23', [], $c);
        expect(app(SuggestWorkout::class)->handle($program)->is($a))->toBeTrue();
    });

    it('suggests the workout planned for the day before the rotation', function () {
        $program = trainingProgram($this->student);
        $upper = app(AddWorkout::class)->handle($program, 'Superiores', Weekday::Monday);
        $legs = app(AddWorkout::class)->handle($program, 'Pernas', Weekday::Wednesday);

        expect(app(SuggestWorkout::class)->handle($program, Carbon::parse('2026-09-30'))->is($legs))->toBeTrue()
            ->and(app(SuggestWorkout::class)->handle($program, Carbon::parse('2026-09-28'))->is($upper))->toBeTrue()
            // Tuesday has nothing planned: the rotation decides.
            ->and(app(SuggestWorkout::class)->handle($program, Carbon::parse('2026-09-29'))->is($upper))->toBeTrue();
    });

    it('trains with the latest program already started, else the next one scheduled', function () {
        $scheduled = trainingProgram($this->student, '2026-10-10');

        expect($this->student->currentProgram()?->is($scheduled))->toBeTrue();

        $old = trainingProgram($this->student, '2026-07-01');
        $current = trainingProgram($this->student, '2026-09-01');

        expect($this->student->currentProgram()?->is($current))->toBeTrue()
            ->and($this->student->currentProgram(Carbon::parse('2026-08-01'))?->is($old))->toBeTrue();
    });
});
