<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\CreateProgram;
use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\ExerciseFavorite;
use App\Models\Student;
use App\Models\User;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create());
});

function libraryWorkout(Student $student, string $name = 'Pernas')
{
    $program = app(CreateProgram::class)->handle($student, ['name' => 'Hipertrofia', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);

    return app(AddWorkout::class)->handle($program, $name, Weekday::Monday);
}

describe('favorites', function () {
    it('stars an exercise, shows only favorites, and unstars it', function () {
        $page = Livewire::test('pages::exercises.index')
            ->call('toggleFavorite', 'api:leg-extensions')
            ->set('onlyFavorites', true)
            ->assertSee(['Extensões de pernas', '1 result'])
            ->assertDontSee('Puxar para baixo');

        expect(ExerciseFavorite::pluck('exercise_key')->all())->toBe(['api:leg-extensions']);

        $page->call('toggleFavorite', 'api:leg-extensions')->assertSee('No favorites yet.');

        expect(ExerciseFavorite::count())->toBe(0);
    });

    it('keeps each personal to their own favorites', function () {
        $colleague = User::factory()->create();
        $this->owner->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->owner->currentTeam);

        ExerciseFavorite::toggleForCurrentUser('api:lat-pulldown');

        $this->actingAs($colleague->fresh());

        expect(ExerciseFavorite::keysForCurrentUser())->toBe([]);
    });

    it('refuses an exercise that does not exist', function () {
        Livewire::test('pages::exercises.index')->call('toggleFavorite', 'api:nope')->assertNotFound();
    });

    it('favorites from the exercise details too', function () {
        Livewire::test('exercise-preview')
            ->dispatch('show-exercise', key: 'api:barbell-squat')
            ->call('toggleFavorite')
            ->assertDispatched('favorites-changed');

        expect(ExerciseFavorite::pluck('exercise_key')->all())->toBe(['api:barbell-squat']);
    });
});

describe('alternatives', function () {
    it('suggests exercises sharing the main muscles, closest first', function () {
        $squat = app(ExerciseCatalog::class)->find('api:barbell-squat');

        expect(app(ExerciseCatalog::class)->alternativesFor($squat)->pluck('name')->all())->toBe(['Extensões de pernas']);

        Livewire::test('exercise-preview')
            ->dispatch('show-exercise', key: 'api:barbell-squat')
            ->assertSeeHtml('data-test="exercise-alternative"')
            ->assertSee('Extensões de pernas');
    });
});

describe('adding to a workout', function () {
    it('opens with the exercises picked in the library', function () {
        Livewire::test('pages::exercises.index')
            ->set('selected', ['api:leg-extensions', 'api:barbell-squat'])
            ->call('addSelected')
            ->assertDispatched('add-to-workout', keys: ['api:leg-extensions', 'api:barbell-squat'])
            ->dispatch('exercises-added')
            ->assertSet('selected', []);
    });

    it('adds the picked exercises to a workout of the student', function () {
        $student = Student::factory()->ownedBy($this->owner)->create(['name' => 'Maria']);
        $workout = libraryWorkout($student);

        Livewire::test('add-to-workout')
            ->dispatch('add-to-workout', keys: ['api:leg-extensions', 'api:barbell-squat', 'api:nope'])
            ->assertSee('Maria')
            ->call('pickStudent', $student->ulid)
            ->assertSet('workoutId', $workout->id)
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('addedTo', $workout->id)
            ->assertDispatched('exercises-added');

        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:leg-extensions', 'api:barbell-squat']);
    });

    it('asks before adding exercises the student must avoid', function () {
        $student = Student::factory()->ownedBy($this->owner)->create();
        $student->restrictions()->create(['target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => 'avoid']);
        $workout = libraryWorkout($student);

        $drawer = Livewire::test('add-to-workout')
            ->dispatch('add-to-workout', keys: ['api:stiff-legged-deadlift'])
            ->call('pickStudent', $student->ulid)
            ->assertSee('Lombar')
            ->call('add')
            ->assertHasErrors(['acceptAvoid']);

        expect($workout->items()->count())->toBe(0);

        $drawer->set('acceptAvoid', true)->call('add')->assertHasNoErrors();

        expect($workout->items()->count())->toBe(1);
    });

    it('needs a workout, and never reaches a student of another personal', function () {
        $student = Student::factory()->ownedBy($this->owner)->create();
        libraryWorkout($student);

        Livewire::test('add-to-workout')
            ->dispatch('add-to-workout', keys: ['api:leg-extensions'])
            ->call('add')
            ->assertHasErrors(['workoutId']);

        $colleague = User::factory()->create();
        $this->owner->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->owner->currentTeam);
        $this->actingAs($colleague->fresh());

        Livewire::test('add-to-workout')
            ->dispatch('add-to-workout', keys: ['api:leg-extensions'])
            ->assertDontSee($student->name)
            ->call('pickStudent', $student->ulid)
            ->assertNotFound();
    });
});

describe('workout builder exercise picker', function () {
    it('browses a muscle group without typing and hands the pick to the builder', function () {
        $workout = libraryWorkout(Student::factory()->ownedBy($this->owner)->create());

        Livewire::test('exercise-picker', ['studentUlid' => $workout->program->student->ulid])
            ->assertDontSee('Puxar para baixo')
            ->call('open')
            ->set('group', 'costas')
            ->assertSee(['Puxar para baixo', 'Levantamento terra'])
            ->assertDontSee('Extensões de pernas')
            ->set('group', '')
            ->set('search', 'extens')
            ->call('pick', 'api:leg-extensions')
            ->assertSet('search', 'extens')
            ->assertDispatched('exercise-picked', key: 'api:leg-extensions');

        Livewire::test('pages::workouts.show', ['student' => $workout->program->student, 'program' => $workout->program, 'workout' => $workout])
            ->dispatch('exercise-picked', key: 'api:leg-extensions');

        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:leg-extensions']);
    });

    it('has the filters of the Exercises page and marks what is already in the workout', function () {
        Livewire::test('exercise-picker', ['inWorkout' => ['api:lat-pulldown' => 2]])
            ->call('open')
            ->set('equipmentFilters', ['cabo'])
            ->assertSee('Puxar para baixo')
            ->assertDontSee('Agachamento com barra')
            ->assertSee('In the workout · 2×')
            ->call('clearFilters')
            ->call('toggleArea', 'quads')
            ->assertSee(['Agachamento com barra', 'Extensões de pernas'])
            ->assertDontSee('Puxar para baixo')
            ->set('levelFilters', ['intermediario'])
            ->assertSee('Agachamento com barra')
            ->assertDontSee('Extensões de pernas')
            ->set('search', 'supino')
            ->assertSeeHtml('data-test="picker-empty"');
    });
});
