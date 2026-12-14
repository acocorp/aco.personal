<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\Create;
use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\Client;
use App\Models\ExerciseFavorite;
use App\Models\User;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeAcoApi();
    $this->actingAs($this->owner = User::factory()->create());
});

function libraryWorkout(Client $client, string $name = 'Pernas')
{
    $program = app(Create::class)->handle($client, ['name' => 'Hipertrofia', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);

    return app(AddWorkout::class)->handle($program, $name, [Weekday::Monday]);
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

    it('adds the picked exercises to a workout of the client', function () {
        $client = Client::factory()->assignedTo($this->owner)->create(['name' => 'Maria']);
        $workout = libraryWorkout($client);

        Livewire::test('add-to-workout')
            ->dispatch('add-to-workout', keys: ['api:leg-extensions', 'api:barbell-squat', 'api:nope'])
            ->assertSee('Maria')
            ->call('pickClient', $client->ulid)
            ->assertSet('workoutId', $workout->id)
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('addedTo', $workout->id)
            ->assertDispatched('exercises-added');

        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:leg-extensions', 'api:barbell-squat']);
    });

    it('asks before adding exercises the client must avoid', function () {
        $client = Client::factory()->assignedTo($this->owner)->create();
        $client->restrictions()->create(['target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => 'avoid']);
        $workout = libraryWorkout($client);

        $drawer = Livewire::test('add-to-workout')
            ->dispatch('add-to-workout', keys: ['api:stiff-legged-deadlift'])
            ->call('pickClient', $client->ulid)
            ->assertSee('Lombar')
            ->call('add')
            ->assertHasErrors(['acceptAvoid']);

        expect($workout->items()->count())->toBe(0);

        $drawer->set('acceptAvoid', true)->call('add')->assertHasNoErrors();

        expect($workout->items()->count())->toBe(1);
    });

    it('needs a workout, and never reaches a client of another personal', function () {
        $client = Client::factory()->assignedTo($this->owner)->create();
        libraryWorkout($client);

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
            ->assertDontSee($client->name)
            ->call('pickClient', $client->ulid)
            ->assertNotFound();
    });
});

describe('workout builder exercise picker', function () {
    it('browses a muscle area without typing and hands the pick to the builder', function () {
        $workout = libraryWorkout(Client::factory()->assignedTo($this->owner)->create());

        Livewire::test('exercise-picker', ['clientUlid' => $workout->program->client->ulid])
            ->assertDontSee('Puxar para baixo')
            ->call('open')
            ->call('toggleArea', 'lats')
            ->assertSee('Puxar para baixo')
            ->assertDontSee('Extensões de pernas')
            ->call('toggleArea', 'lats')
            ->set('search', 'extens')
            ->call('pick', 'api:leg-extensions')
            ->assertSet('search', 'extens')
            ->assertDispatched('exercise-picked', key: 'api:leg-extensions');

        Livewire::test('pages::workouts.show', ['client' => $workout->program->client, 'program' => $workout->program, 'workout' => $workout])
            ->dispatch('exercise-picked', key: 'api:leg-extensions');

        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:leg-extensions']);
    });

    it('has the filters of the Exercises page and marks what is already in the workout', function () {
        Livewire::test('exercise-picker', ['lineup' => [
            ['id' => 1, 'key' => 'api:lat-pulldown', 'name' => 'Puxada', 'linked' => false, 'label' => '1', 'place' => null, 'summary' => ''],
            ['id' => 2, 'key' => 'api:lat-pulldown', 'name' => 'Puxada', 'linked' => false, 'label' => '2', 'place' => null, 'summary' => ''],
        ]])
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

    it('lists what is in the workout, in order, and hands reorders and removals to the builder', function () {
        Livewire::test('exercise-picker', ['lineup' => [
            ['id' => 7, 'key' => 'api:leg-extensions', 'name' => 'Extensões de pernas', 'linked' => true, 'label' => 'A1', 'place' => 'first', 'summary' => '2 exercises · rest after A2'],
            ['id' => 9, 'key' => 'api:lat-pulldown', 'name' => 'Puxar para baixo', 'linked' => false, 'label' => 'A2', 'place' => 'last', 'summary' => '2 exercises · rest after A2'],
        ]])
            ->assertSeeInOrder(['Superset', 'A1', 'Extensões de pernas', 'A2', 'Puxar para baixo'])
            ->assertSeeHtml('data-test="workout-item-unlink"')
            ->call('move', 9, 0)
            ->assertDispatched('workout-item-moved', itemId: 9, position: 0)
            ->call('linkItem', 7, false)
            ->assertDispatched('workout-item-linked', itemId: 7, linked: false)
            ->call('drop', 7)
            ->assertDispatched('workout-item-removed', itemId: 7);
    });

    it('reorders, links and removes from the picker list on the workout page', function () {
        $workout = libraryWorkout(Client::factory()->assignedTo($this->owner)->create());

        $page = Livewire::test('pages::workouts.show', ['client' => $workout->program->client, 'program' => $workout->program, 'workout' => $workout])
            ->dispatch('exercise-picked', key: 'api:leg-extensions')
            ->dispatch('exercise-picked', key: 'api:lat-pulldown');

        [$legs, $back] = $workout->items()->pluck('id')->all();

        $page->dispatch('workout-item-moved', itemId: $back, position: 0);
        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:lat-pulldown', 'api:leg-extensions']);

        $page->dispatch('workout-item-linked', itemId: $back, linked: true);
        expect($workout->items()->pluck('linked')->all())->toBe([true, false]);

        $page->dispatch('workout-item-removed', itemId: $legs);
        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:lat-pulldown']);
    });
});
