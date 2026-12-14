<?php

use App\Actions\Appointments\Schedule;
use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\Create;
use App\Actions\Sessions\Record;
use App\Actions\Students\SummarizeHighlights;
use App\Enums\AppointmentStatus;
use App\Enums\Weekday;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-30 10:00');
    $this->actingAs($this->owner = User::factory()->create());
    $this->student = Student::factory()->assignedTo($this->owner)->create(['name' => 'Maria']);
    $this->program = app(Create::class)->handle($this->student, ['name' => 'Base', 'startsOn' => '2026-09-14', 'validity' => 'days', 'days' => 28], $this->owner);
    app(AddWorkout::class)->handle($this->program, 'Superiores', [Weekday::Monday]);
    app(AddWorkout::class)->handle($this->program, 'Inferiores', [Weekday::Wednesday]);
    $this->program->load('workouts');
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<string, float>  $loads
 */
function trained(User $actor, Student $student, string $on, array $loads = []): void
{
    app(Record::class)->handle($actor, $student, null, [
        'performedOn' => $on,
        'status' => 'done',
        'items' => collect($loads)->map(fn (float $kg, string $key) => [
            'workoutItemId' => null, 'exerciseKey' => $key, 'exerciseName' => ucfirst(str_replace('api:', '', $key)),
            'done' => true, 'sets' => 3, 'reps' => '10', 'loadKg' => $kg,
        ])->values()->all(),
    ]);
}

it('measures a phase in weeks and plans it by the days of its workouts', function () {
    expect($this->program->weeks())->toBe(4)
        ->and($this->program->week())->toBe(3)
        ->and($this->program->week(Carbon::parse('2026-09-01')))->toBe(1)
        ->and($this->program->week(Carbon::parse('2026-12-01')))->toBe(4)
        ->and($this->program->weekdays())->toBe([1, 3])
        ->and($this->program->adherence(3, 2))->toBe(75)
        ->and($this->program->adherence(9, 2))->toBe(100);
});

it('has no adherence when no workout has a day', function () {
    $program = app(Create::class)->handle($this->student, ['name' => 'Livre', 'startsOn' => '2026-09-28', 'validity' => 'days', 'days' => 7], $this->owner);
    app(AddWorkout::class)->handle($program, 'Livre');

    expect($program->load('workouts')->adherence(3))->toBeNull();
});

it('sums up the week, the streak, the phase frequency and the best load gain', function () {
    trained($this->owner, $this->student, '2026-09-14', ['api:squat' => 40.0, 'api:row' => 30.0]);
    trained($this->owner, $this->student, '2026-09-16');
    trained($this->owner, $this->student, '2026-09-21', ['api:squat' => 45.0, 'api:row' => 32.0]);
    trained($this->owner, $this->student, '2026-09-28', ['api:squat' => 50.0]);
    trained($this->owner, $this->student, '2026-09-30');
    app(Schedule::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60)
        ->each(fn ($appointment) => $appointment->update(['status' => AppointmentStatus::Missed]));

    $highlights = app(SummarizeHighlights::class)->handle($this->student, $this->program);

    expect($highlights)->toMatchArray([
        'planned' => [1, 3],
        'missed' => [2],
        'streak' => 1,
        'adherence' => 83,
        'record' => ['name' => 'Squat', 'max' => 50.0, 'gain' => 10.0],
    ])->and($highlights['done'])->toEqualCanonicalizing([1, 3]);
});

it('shows the highlights and the current phase on the student page', function () {
    trained($this->owner, $this->student, '2026-09-28');

    $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
        ->assertOk()
        ->assertSeeHtml('data-test="student-phase"')
        ->assertSee('Week 3 of 4')
        ->assertSee('Phase frequency');
});

it('starts a student without a phase from zero', function () {
    $student = Student::factory()->assignedTo($this->owner)->create();

    expect(app(SummarizeHighlights::class)->handle($student, null))->toMatchArray([
        'planned' => [],
        'done' => [],
        'adherence' => null,
        'record' => null,
    ]);
});
