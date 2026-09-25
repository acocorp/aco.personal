<?php

use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Enums\TeamRole;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronoGymApi();
    $this->actingAs($this->owner = User::factory()->create());
    $this->student = Student::factory()->ownedBy($this->owner)->create(['name' => 'Maria']);
});

function makeProgram(Student $student): Program
{
    return app(CreateProgram::class)->handle($student, [
        'name' => 'Hipertrofia', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30,
    ]);
}

function editor(Program $program)
{
    return Livewire::test('pages::programs.show', ['student' => $program->student, 'program' => $program]);
}

describe('creating', function () {
    it('creates a program for a number of days and opens the editor', function () {
        Livewire::test('pages::programs.create', ['student' => $this->student])
            ->set('name', 'Adaptação')
            ->set('days', 45)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $program = $this->student->programs()->firstOrFail();

        expect($program->lengthInDays())->toBe(45)
            ->and($program->workouts()->count())->toBe(1);
    });

    it('creates a program until a date and rejects an end before the start', function () {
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

    it('lists programs with their status on the student page', function () {
        makeProgram($this->student);

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertOk()
            ->assertSee('Hipertrofia')
            ->assertSee('Active');
    });
});

describe('editor', function () {
    it('flags search results that hit a restriction', function () {
        $this->student->restrictions()->create([
            'target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => 'avoid',
        ]);

        editor(makeProgram($this->student))
            ->set('query', 'agachamento')
            ->assertSee('Agachamento com barra')
            ->assertSeeHtml('data-test="exercise-option"')
            ->assertSee('Lombar');
    });

    it('adds an exercise without conflicts right away', function () {
        $program = makeProgram($this->student);

        editor($program)->call('addExercise', 'api:lat-pulldown')->assertSee('Puxar para baixo');

        expect($program->workouts()->first()->items()->pluck('exercise_key')->all())->toBe(['api:lat-pulldown']);
    });

    it('asks for confirmation before adding an exercise the student must avoid', function () {
        $this->student->restrictions()->create([
            'target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => 'avoid',
        ]);
        $program = makeProgram($this->student);
        $items = fn () => $program->workouts()->first()->items()->count();

        $page = editor($program)->call('addExercise', 'api:stiff-legged-deadlift');

        expect($items())->toBe(0);
        $page->assertSet('pendingKey', 'api:stiff-legged-deadlift');

        $page->call('confirmPending');

        expect($items())->toBe(1);
    });

    it('adds an exercise with a caution restriction without asking', function () {
        $this->student->restrictions()->create([
            'target_type' => 'muscle_group', 'target_slug' => 'pernas', 'target_name' => 'Pernas', 'severity' => 'caution',
        ]);
        $program = makeProgram($this->student);

        editor($program)->call('addExercise', 'api:leg-extensions')->assertSet('pendingKey', null);

        expect($program->workouts()->first()->items()->count())->toBe(1);
    });

    it('adds workouts, names them and deletes all but the last', function () {
        $program = makeProgram($this->student);

        $page = editor($program)->call('addWorkout');
        expect($program->workouts()->pluck('label')->all())->toBe(['A', 'B']);

        $page->set('workoutName', 'Inferiores')->call('saveWorkoutName');
        expect($program->workouts()->where('label', 'B')->value('name'))->toBe('Inferiores');

        $page->call('deleteWorkout')->call('deleteWorkout');
        expect($program->workouts()->count())->toBe(1);
    });

    it('reorders and removes items of the current workout only', function () {
        $program = makeProgram($this->student);
        $workout = $program->workouts()->firstOrFail();
        $catalog = app(ExerciseCatalog::class);
        $a = app(AddWorkoutItem::class)->handle($workout, $catalog->find('api:lat-pulldown'));
        $b = app(AddWorkoutItem::class)->handle($workout, $catalog->find('api:barbell-squat'));

        editor($program)->call('moveItem', $b->id, 0)->call('removeItem', $a->id);

        expect($workout->items()->pluck('id')->all())->toBe([$b->id]);
    });

    it('saves item fields from the item row', function () {
        $program = makeProgram($this->student);
        $item = app(AddWorkoutItem::class)->handle($program->workouts()->first(), app(ExerciseCatalog::class)->find('api:barbell-squat'));

        Livewire::test('pages::programs.workout-item', ['item' => $item])
            ->set('sets', 5)
            ->set('reps', '8-12')
            ->set('load', '40kg')
            ->set('restSeconds', 90)
            ->assertHasNoErrors();

        expect($item->fresh()->only(['sets', 'reps', 'load', 'rest_seconds']))
            ->toBe(['sets' => 5, 'reps' => '8-12', 'load' => '40kg', 'rest_seconds' => 90]);
    });

    it('renews into a new program and opens it', function () {
        $program = makeProgram($this->student);

        editor($program)->call('renew')->assertRedirect();

        expect($this->student->programs()->count())->toBe(2)
            ->and($this->student->programs()->first()->renewed_from_id)->toBe($program->id);
    });
});

describe('access', function () {
    it('returns 404 when the program belongs to another student', function () {
        $program = makeProgram($this->student);
        $other = Student::factory()->ownedBy($this->owner)->create();

        $this->get(route('programs.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $other->ulid, 'program' => $program->ulid]))
            ->assertNotFound();
    });

    it('forbids a colleague from opening or editing the program', function () {
        $program = makeProgram($this->student);
        $colleague = User::factory()->create();
        $this->owner->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->owner->currentTeam);
        $item = app(AddWorkoutItem::class)->handle($program->workouts()->first(), app(ExerciseCatalog::class)->find('api:barbell-squat'));

        $this->actingAs($colleague->fresh());

        $this->get(route('programs.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid, 'program' => $program->ulid]))
            ->assertForbidden();

        Livewire::test('pages::programs.workout-item', ['item' => $item])->set('sets', 9)->assertForbidden();

        expect($item->fresh()->sets)->toBe(3);
    });
});
