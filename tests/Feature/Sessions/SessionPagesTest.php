<?php

use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Actions\Sessions\LogWorkoutSession;
use App\Enums\AppointmentStatus;
use App\Enums\SessionStatus;
use App\Enums\TeamRole;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00');
    fakeAcoApi();
    $this->actingAs($this->owner = User::factory()->create());
    $this->student = Student::factory()->ownedBy($this->owner)->create(['name' => 'Maria']);
});

afterEach(fn () => Carbon::setTestNow());

/**
 * A program whose first workout, "Superiores" (any day), has a pulldown
 * (planned 20kg) and a squat (planned by RPE).
 */
function plannedProgram(Student $student): Program
{
    $program = app(CreateProgram::class)->handle($student, ['name' => 'Hipertrofia', 'startsOn' => '2026-09-01', 'validity' => 'days', 'days' => 60]);
    $workout = app(AddWorkout::class)->handle($program, 'Superiores');
    $catalog = app(ExerciseCatalog::class);

    app(AddWorkoutItem::class)->handle($workout, $catalog->find('api:lat-pulldown'))->update(['load' => '20kg']);
    app(AddWorkoutItem::class)->handle($workout, $catalog->find('api:barbell-squat'))->update(['sets' => 4, 'reps' => '8', 'load' => 'RPE 8']);

    return $program;
}

function sessionsTeamMember(User $owner): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

function workoutScreen(Workout $workout)
{
    return Livewire::test('pages::workouts.show', ['student' => $workout->program->student, 'program' => $workout->program, 'workout' => $workout]);
}

describe('logging a workout', function () {
    it('prefills the planned exercises, with a plain planned load in kilograms', function () {
        plannedProgram($this->student);

        $page = Livewire::test('pages::sessions.create', ['student' => $this->student])
            ->assertSee('Puxar para baixo')
            ->assertSee('Plan: 4 × 8 · RPE 8');

        expect($page->get('items'))->toHaveCount(2)
            ->and($page->get('items.0.load'))->toBe('20')
            ->and($page->get('items.1.sets'))->toBe(4)
            ->and($page->get('items.1.load'))->toBe('');
    });

    it('prefills the load lifted last time and says when it was', function () {
        $program = plannedProgram($this->student);
        $item = $program->workouts()->firstOrFail()->items()->firstOrFail();

        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, [
            'performedOn' => '2026-09-21', 'status' => 'done',
            'items' => [['workoutItemId' => $item->id, 'exerciseKey' => 'api:lat-pulldown', 'exerciseName' => 'Puxar para baixo', 'done' => true, 'sets' => 3, 'reps' => '10', 'loadKg' => 22.5]],
        ]);

        Livewire::test('pages::sessions.create', ['student' => $this->student])
            ->assertSet('items.0.load', '22.5')
            ->assertSee('Last time (21/09): 3 × 10 · 22.5 kg');
    });

    it('suggests the next workout in the rotation', function () {
        $program = plannedProgram($this->student);
        $b = app(AddWorkout::class)->handle($program);
        app(LogWorkoutSession::class)->handle($this->owner, $this->student, $program->workouts()->firstOrFail(), [
            'performedOn' => '2026-09-26', 'status' => 'done', 'items' => [],
        ]);

        Livewire::test('pages::sessions.create', ['student' => $this->student])
            ->assertSet('workoutId', $b->id)
            ->assertSet('items', []);
    });

    it('saves a partial session with effort and feedback', function () {
        plannedProgram($this->student);

        Livewire::test('pages::sessions.create', ['student' => $this->student])
            ->set('items.0.load', '25,5')
            ->set('items.1.done', false)
            ->assertSee('Partial')
            ->set('difficulty', 4)
            ->assertSee('Hard')
            ->set('feedback', 'Cansada, agachamento ficou para a próxima')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $session = WorkoutSession::query()->with('items')->firstOrFail();

        expect($session->status)->toBe(SessionStatus::Partial)
            ->and($session->workout_label)->toBe('Superiores')
            ->and($session->difficulty?->value)->toBe(4)
            ->and($session->feedback)->toBe('Cansada, agachamento ficou para a próxima')
            ->and($session->items->pluck('exercise_name')->all())->toBe(['Puxar para baixo', 'Agachamento com barra'])
            ->and($session->items[0]->load_kg)->toBe('25.50')
            ->and($session->items[1]->done)->toBeFalse();
    });

    it('rejects a load that is not a number of kilograms and a date in the future', function () {
        plannedProgram($this->student);

        Livewire::test('pages::sessions.create', ['student' => $this->student])
            ->set('items.0.load', 'pesado')
            ->set('performedOn', '2026-09-29')
            ->call('save')
            ->assertHasErrors(['items.0.load', 'performedOn']);

        expect(WorkoutSession::count())->toBe(0);
    });

    it('ignores a workout that belongs to another student', function () {
        plannedProgram($this->student);
        $other = plannedProgram(Student::factory()->ownedBy($this->owner)->create());

        Livewire::test('pages::sessions.create', ['student' => $this->student])
            ->set('workoutId', $other->workouts()->value('id'))
            ->call('save')
            ->assertHasErrors(['workoutId']);
    });

    it('logs a free workout when the student has no program', function () {
        Livewire::test('pages::sessions.create', ['student' => $this->student])
            ->assertSee('No program yet')
            ->assertSet('workoutId', 0)
            ->set('difficulty', 2)
            ->call('save')
            ->assertHasNoErrors();

        expect(WorkoutSession::firstOrFail()->workout_label)->toBe('Free workout');
    });

    it('opens the workout asked for by the program page', function () {
        $program = plannedProgram($this->student);
        $b = app(AddWorkout::class)->handle($program);

        Livewire::withQueryParams(['treino' => $b->id])
            ->test('pages::sessions.create', ['student' => $this->student])
            ->assertSet('workoutId', $b->id);

        workoutScreen($b)->assertSeeHtml('data-test="workout-log"');
    });

    it('is forbidden to a personal who does not train the student', function () {
        $this->actingAs(sessionsTeamMember($this->owner))
            ->get(route('sessions.create', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertForbidden();
    });
});

describe('from the agenda', function () {
    it('logs the workout of an appointment, marks it done and returns to the agenda', function () {
        plannedProgram($this->student);
        $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-27 07:00'), 60)->first();

        Livewire::test('pages::agenda.index')
            ->call('open', $appointment->ulid)
            ->assertSeeHtml('data-test="appointment-log"');

        Livewire::withQueryParams(['agenda' => $appointment->ulid])
            ->test('pages::sessions.create', ['student' => $this->student])
            ->assertSet('performedOn', '2026-09-27')
            ->assertSee('It will be marked as done')
            ->call('save')
            ->assertRedirectContains('/agenda');

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Done)
            ->and(WorkoutSession::firstOrFail()->appointment_id)->toBe($appointment->id);

        Livewire::test('pages::agenda.index')
            ->call('open', $appointment->ulid)
            ->assertSee('Workout logged: Superiores')
            ->assertDontSeeHtml('data-test="appointment-log"');

        Livewire::withQueryParams(['agenda' => $appointment->ulid])
            ->test('pages::sessions.create', ['student' => $this->student])
            ->assertRedirect();
    });

    it('offers no logging for a future appointment', function () {
        $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-30 07:00'), 60)->first();

        Livewire::test('pages::agenda.index')
            ->call('open', $appointment->ulid)
            ->assertDontSeeHtml('data-test="appointment-log"');
    });
});

describe('on the student page', function () {
    it('lists logged workouts, shows one and removes it', function () {
        $program = plannedProgram($this->student);
        $item = $program->workouts()->firstOrFail()->items()->firstOrFail();

        $session = app(LogWorkoutSession::class)->handle($this->owner, $this->student, $program->workouts()->firstOrFail(), [
            'performedOn' => '2026-09-26', 'status' => 'partial', 'difficulty' => 3, 'feedback' => 'Sem dor',
            'items' => [
                ['workoutItemId' => $item->id, 'exerciseKey' => 'api:lat-pulldown', 'exerciseName' => 'Puxar para baixo', 'done' => true, 'sets' => 3, 'reps' => '10', 'loadKg' => 30.0],
                ['workoutItemId' => null, 'exerciseKey' => 'api:barbell-squat', 'exerciseName' => 'Agachamento com barra', 'done' => false, 'sets' => 4, 'reps' => '8', 'loadKg' => null],
            ],
        ]);

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertOk()
            ->assertSee('Logged workouts')
            ->assertSee('1 of 2 exercises')
            ->assertDontSee('Workout logged: Superiores (Partial)'); // the list above says it; notes and changes do not repeat it

        Livewire::test('pages::students.sessions-panel', ['student' => $this->student])
            ->assertSee('1 workout in the last 30 days.')
            ->assertSeeHtml('data-test="workout-session"')
            ->assertSeeHtml('open-workout-session');

        Livewire::test('pages::students.session-drawer', ['student' => $this->student])
            ->dispatch('open-workout-session', ulid: $session->ulid)
            ->assertSee('3 × 10 · 30 kg')
            ->assertSee('Not done')
            ->assertSee('Sem dor')
            ->call('delete')
            ->assertDispatched('student-history-changed');

        Livewire::test('pages::students.sessions-panel', ['student' => $this->student])
            ->assertSee('No workouts logged yet.');

        expect(WorkoutSession::count())->toBe(0)
            ->and(Activity::query()->where('event', 'session_removed')->exists())->toBeTrue();
    });

    it('pages through older workouts', function () {
        foreach (range(1, 12) as $day) {
            app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, [
                'performedOn' => sprintf('2026-09-%02d', $day), 'status' => 'done', 'items' => [],
            ]);
        }

        Livewire::test('pages::students.sessions-panel', ['student' => $this->student])
            ->assertSeeHtml('data-test="workout-sessions-more"')
            ->call('showMore')
            ->assertDontSeeHtml('data-test="workout-sessions-more"');
    });

    it('keeps another personal from opening a student workout', function () {
        $session = app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, [
            'performedOn' => '2026-09-26', 'status' => 'done', 'items' => [],
        ]);

        Livewire::actingAs(sessionsTeamMember($this->owner))
            ->test('pages::students.session-drawer', ['student' => $this->student])
            ->assertForbidden();

        Livewire::actingAs($this->owner)
            ->test('pages::students.session-drawer', ['student' => $this->student])
            ->call('open', $session->ulid)
            ->assertSee('Logged by')
            ->call('open', 'not-a-session')
            ->assertNotFound();
    });
});
