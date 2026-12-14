<?php

use App\Actions\Appointments\Schedule;
use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\Create;
use App\Actions\Sessions\Record;
use App\Enums\AppointmentStatus;
use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeAcoApi();
    $this->actingAs($this->owner = User::factory()->create());
    $this->student = Student::factory()->assignedTo($this->owner)->create(['name' => 'Maria', 'phone' => '(11) 98765-4321']);
});

function makeProgram(Student $student): Program
{
    return app(Create::class)->handle($student, [
        'name' => 'Hipertrofia', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30,
    ]);
}

function phasePage(Program $program)
{
    return Livewire::test('pages::programs.show', ['student' => $program->student, 'program' => $program]);
}

function workoutPage(Workout $workout)
{
    return Livewire::test('pages::workouts.show', ['student' => $workout->program->student, 'program' => $workout->program, 'workout' => $workout]);
}

function upperBody(Program $program): Workout
{
    return app(AddWorkout::class)->handle($program, 'Superiores', [Weekday::Monday]);
}

describe('creating a phase', function () {
    it('creates an empty phase for a number of days and opens it', function () {
        Livewire::test('pages::programs.create', ['student' => $this->student])
            ->set('name', 'Adaptação')
            ->set('days', 45)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $program = $this->student->programs()->firstOrFail();

        expect($program->lengthInDays())->toBe(45)
            ->and($program->workouts()->count())->toBe(0);
    });

    it('creates a phase until a date and rejects an end before the start', function () {
        Livewire::test('pages::programs.create', ['student' => $this->student])
            ->set('name', 'Adaptação')
            ->set('validity', 'date')
            ->set('startsOn', '2026-10-10')
            ->set('endsOn', '2026-10-01')
            ->call('save')
            ->assertHasErrors(['endsOn'])
            ->set('endsOn', '2026-11-10')
            ->call('save')
            ->assertHasNoErrors();

        expect($this->student->programs()->firstOrFail()->ends_on->toDateString())->toBe('2026-11-10');
    });

    it('lists phases with their status on the student page', function () {
        makeProgram($this->student);

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertOk()
            ->assertSee('Hipertrofia')
            ->assertSee('Ongoing');
    });
});

describe('phase page', function () {
    it('leads back through the student\'s phases, and the workout through its phase', function () {
        $program = makeProgram($this->student);
        $workout = app(AddWorkout::class)->handle($program, 'Superiores', [Weekday::Monday]);
        $phasesUrl = e(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]).'#fases');

        phasePage($program)
            ->assertSeeInOrder(['Students', $this->student->name, 'Phases'])
            ->assertSeeHtml('href="'.$phasesUrl.'"');

        Livewire::test('pages::workouts.show', ['student' => $this->student, 'program' => $program, 'workout' => $workout])
            ->assertSeeInOrder(['Students', $this->student->name, 'Phases', 'Hipertrofia'])
            ->assertSeeHtml('href="'.$phasesUrl.'"')
            ->assertSeeHtml('data-test="crumb-phase"');
    });

    it('starts empty and adds a named workout for a weekday', function () {
        $program = makeProgram($this->student);

        phasePage($program)
            ->assertSeeHtml('data-test="phase-empty"')
            ->call('createWorkout')
            ->set('workoutName', 'Superiores')
            ->set('workoutDays', [Weekday::Monday->value, Weekday::Saturday->value])
            ->call('saveWorkout')
            ->assertHasNoErrors()
            ->assertDontSeeHtml('data-test="phase-empty"')
            ->assertSee('Superiores')
            ->assertSee('Monday and Saturday');

        $workout = $program->workouts()->firstOrFail();

        expect($workout->name)->toBe('Superiores')
            ->and($workout->weekdays->all())->toBe([Weekday::Monday, Weekday::Saturday])
            ->and($workout->label)->toBe('A');
    });

    it('adds a workout for any day and needs a name', function () {
        $program = makeProgram($this->student);

        phasePage($program)
            ->call('createWorkout')
            ->call('saveWorkout')
            ->assertHasErrors(['workoutName'])
            ->set('workoutName', 'Cardio')
            ->call('saveWorkout')
            ->assertHasNoErrors()
            ->assertSee('Any day');

        expect($program->workouts()->firstOrFail()->weekdays)->toBeEmpty();
    });

    it('lists the workouts top to bottom, linking to each one', function () {
        $program = makeProgram($this->student);
        $upper = upperBody($program);
        app(AddWorkout::class)->handle($program, 'Pernas', [Weekday::Wednesday]);

        phasePage($program)
            ->assertSeeInOrder(['Superiores', 'Pernas'])
            ->assertSeeHtml(route('workouts.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid, 'program' => $program->ulid, 'workout' => $upper->id]));
    });

    it('edits the name and day of a workout, and deletes it', function () {
        $program = makeProgram($this->student);
        $workout = upperBody($program);

        $page = phasePage($program)
            ->call('editWorkout', $workout->id)
            ->assertSet('workoutName', 'Superiores')
            ->assertSet('workoutDays', [Weekday::Monday->value])
            ->set('workoutName', 'Peito e costas')
            ->set('workoutDays', [])
            ->call('saveWorkout');

        expect($workout->fresh()->name)->toBe('Peito e costas')
            ->and($workout->fresh()->weekdays)->toBeEmpty();

        $page->call('deleteWorkout', $workout->id)->assertSeeHtml('data-test="phase-empty"');

        expect($program->workouts()->count())->toBe(0);
    });

    it('renews into a new phase with the same workouts and days', function () {
        $program = makeProgram($this->student);
        upperBody($program);

        phasePage($program)->call('renew')->assertRedirect();

        $renewal = $this->student->programs()->first();

        expect($renewal->renewed_from_id)->toBe($program->id)
            ->and($renewal->workouts()->first()->name)->toBe('Superiores')
            ->and($renewal->workouts()->first()->weekdays->all())->toBe([Weekday::Monday]);
    });
});

describe('workout page', function () {
    it('flags search results that hit a restriction', function () {
        $this->student->restrictions()->create([
            'target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => 'avoid',
        ]);

        Livewire::test('exercise-picker', ['studentUlid' => $this->student->ulid])
            ->call('open')
            ->set('search', 'agachamento')
            ->assertSee('Agachamento com barra')
            ->assertSeeHtml('data-test="picker-option"')
            ->assertSeeHtml('data-test="picker-conflict"')
            ->assertSee('Lombar');
    });

    it('adds an exercise without conflicts right away', function () {
        $workout = upperBody(makeProgram($this->student));

        workoutPage($workout)->call('addExercise', 'api:lat-pulldown')->assertSee('Puxar para baixo');

        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:lat-pulldown']);
    });

    it('asks for confirmation before adding an exercise the student must avoid', function () {
        $this->student->restrictions()->create([
            'target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => 'avoid',
        ]);
        $workout = upperBody(makeProgram($this->student));

        $page = workoutPage($workout)->call('addExercise', 'api:stiff-legged-deadlift');

        expect($workout->items()->count())->toBe(0);
        $page->assertSet('pendingKey', 'api:stiff-legged-deadlift');

        $page->call('confirmPending');

        expect($workout->items()->count())->toBe(1);
    });

    it('adds an exercise with a caution restriction without asking', function () {
        $this->student->restrictions()->create([
            'target_type' => 'muscle_group', 'target_slug' => 'pernas', 'target_name' => 'Pernas', 'severity' => 'caution',
        ]);
        $workout = upperBody(makeProgram($this->student));

        workoutPage($workout)->call('addExercise', 'api:leg-extensions')->assertSet('pendingKey', null);

        expect($workout->items()->count())->toBe(1);
    });

    it('reorders and removes exercises', function () {
        $workout = upperBody(makeProgram($this->student));
        $catalog = app(ExerciseCatalog::class);
        $a = app(AddWorkoutItem::class)->handle($workout, $catalog->find('api:lat-pulldown'));
        $b = app(AddWorkoutItem::class)->handle($workout, $catalog->find('api:barbell-squat'));

        workoutPage($workout)->call('moveItem', $b->id, 0)->call('removeItem', $a->id);

        expect($workout->items()->pluck('id')->all())->toBe([$b->id]);
    });

    it('saves item fields from the item row', function () {
        $item = app(AddWorkoutItem::class)->handle(upperBody(makeProgram($this->student)), app(ExerciseCatalog::class)->find('api:barbell-squat'));

        Livewire::test('pages::programs.workout-item', ['item' => $item])
            ->set('sets', 5)
            ->set('reps', '8-12')
            ->set('load', '40kg')
            ->set('restSeconds', 90)
            ->assertHasNoErrors();

        expect($item->fresh()->only(['sets', 'reps', 'load', 'rest_seconds']))
            ->toBe(['sets' => 5, 'reps' => '8-12', 'load' => '40kg', 'rest_seconds' => 90]);
    });

    it('edits its name and day, and deleting it goes back to the phase', function () {
        $workout = upperBody(makeProgram($this->student));

        workoutPage($workout)
            ->call('editWorkout')
            ->set('workoutName', 'Superiores A')
            ->set('workoutDays', [(string) Weekday::Friday->value, (string) Weekday::Tuesday->value])
            ->call('saveWorkout')
            ->assertHasNoErrors()
            ->assertSee('Superiores A');

        expect($workout->fresh()->weekdays->all())->toBe([Weekday::Tuesday, Weekday::Friday]);

        workoutPage($workout->fresh())->call('deleteWorkout')->assertRedirect();

        expect(Workout::count())->toBe(0);
    });
});

describe('student details sidebar', function () {
    it('shows contacts, phases, workouts, frequency, restrictions, profile and notes', function () {
        Carbon::setTestNow('2026-09-28 10:00');
        $program = makeProgram($this->student);
        $old = app(Create::class)->handle($this->student, ['name' => 'Adaptação', 'startsOn' => '2026-07-01', 'validity' => 'days', 'days' => 30]);
        $this->student->restrictions()->create(['target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => 'avoid', 'note' => 'Hérnia L5']);
        $this->student->tags()->create(['name' => 'iniciante']);
        $this->student->notes()->create(['author_id' => $this->owner->id, 'body' => 'Prefere máquinas']);
        app(Record::class)->handle($this->owner, $this->student, null, ['performedOn' => '2026-09-27', 'status' => 'done', 'items' => []]);
        app(Schedule::class)->handle($this->student, Carbon::parse('2026-09-21 07:00'), 60, weeks: 2)
            ->each(fn ($appointment, $index) => $appointment->update(['status' => $index === 0 ? AppointmentStatus::Done : AppointmentStatus::Missed]));

        Livewire::test('pages::students.summary', ['student' => $this->student, 'program' => $program])
            ->assertSee('(11) 98765-4321')
            ->assertSeeHtml('https://wa.me/5511987654321')
            ->assertSeeInOrder(['Hipertrofia', 'Adaptação'])
            ->assertSeeHtml('aria-current="page"')
            ->assertSee('Free workout')
            ->assertSee('1 workout in the last 30 days.')
            ->assertSee('Attendance: 1 of 2 sessions (50%).')
            ->assertSee('Hérnia L5')
            ->assertSee('iniciante')
            ->assertSee('Prefere máquinas');

        Carbon::setTestNow();
    });

    it('takes a quick note that shows up in the history', function () {
        Livewire::test('pages::students.summary', ['student' => $this->student])
            ->set('note', 'Joelho dolorido às segundas')
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertSee('Joelho dolorido às segundas');

        expect($this->student->notes()->value('body'))->toBe('Joelho dolorido às segundas');
    });

    it('sits next to the phase and the workout pages', function () {
        $program = makeProgram($this->student);
        $workout = upperBody($program);
        $params = ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid, 'program' => $program->ulid];

        $this->get(route('programs.show', $params))->assertOk()->assertSeeHtml('data-test="student-summary"');
        $this->get(route('workouts.show', [...$params, 'workout' => $workout->id]))->assertOk()->assertSeeHtml('data-test="student-summary"');
    });
});

describe('access', function () {
    it('returns 404 when the phase or the workout belongs elsewhere', function () {
        $program = makeProgram($this->student);
        $other = Student::factory()->assignedTo($this->owner)->create();
        $foreignWorkout = upperBody(makeProgram($other));
        $team = $this->owner->currentTeam->slug;

        $this->get(route('programs.show', ['current_team' => $team, 'student' => $other->ulid, 'program' => $program->ulid]))->assertNotFound();
        $this->get(route('workouts.show', ['current_team' => $team, 'student' => $this->student->ulid, 'program' => $program->ulid, 'workout' => $foreignWorkout->id]))->assertNotFound();
    });

    it('forbids a colleague from opening or editing the phase and its workouts', function () {
        $program = makeProgram($this->student);
        $workout = upperBody($program);
        $colleague = User::factory()->create();
        $this->owner->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->owner->currentTeam);
        $item = app(AddWorkoutItem::class)->handle($workout, app(ExerciseCatalog::class)->find('api:barbell-squat'));
        $params = ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid, 'program' => $program->ulid];

        $this->actingAs($colleague->fresh());

        $this->get(route('programs.show', $params))->assertForbidden();
        $this->get(route('workouts.show', [...$params, 'workout' => $workout->id]))->assertForbidden();

        Livewire::test('pages::programs.workout-item', ['item' => $item])->set('sets', 9)->assertForbidden();

        expect($item->fresh()->sets)->toBe(3);
    });
});
