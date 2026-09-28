<?php

use App\Enums\TeamRole;
use App\Models\CustomExercise;
use App\Models\ExerciseAlias;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => fakeKronofitGymApi());

function personalIn(User $owner): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

it('searches the catalog from the page', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::exercises.index')
        ->set('search', 'puxada')
        ->assertSee('Puxar para baixo')
        ->assertDontSee('Agachamento com barra');
});

it('creates a custom exercise with muscles from the catalog', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::exercises.index')
        ->call('create')
        ->set('name', 'Agachamento sissy')
        ->set('primaryMuscles', ['quadriceps'])
        ->set('auxMuscles', ['lombar', 'quadriceps'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Agachamento sissy');

    $exercise = CustomExercise::firstOrFail();

    expect($exercise->primary_muscles)->toEqual([['slug' => 'quadriceps', 'name' => 'Quadríceps', 'group' => 'pernas']])
        ->and(array_column($exercise->aux_muscles, 'slug'))->toBe(['lombar']);
});

it('requires a main muscle and rejects unknown ones', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::exercises.index')
        ->set('name', 'Sem músculo')
        ->call('save')
        ->assertHasErrors(['primaryMuscles'])
        ->set('primaryMuscles', ['inventado'])
        ->call('save')
        ->assertHasErrors(['primaryMuscles.0']);
});

it('lets a personal create but not edit or delete custom exercises', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner);
    $exercise = CustomExercise::create(['name' => 'Remada no TRX', 'primary_muscles' => [], 'aux_muscles' => []]);

    $this->actingAs(personalIn($owner));

    Livewire::test('pages::exercises.index')->call('edit', $exercise->id)->assertForbidden();
    Livewire::test('pages::exercises.index')->call('delete', $exercise->id)->assertForbidden();

    expect(CustomExercise::whereKey($exercise->id)->exists())->toBeTrue();
});

it('adds and removes aliases that feed the search', function () {
    $this->actingAs(User::factory()->create());

    $page = Livewire::test('pages::exercises.index')
        ->call('openAliases', 'api:lat-pulldown')
        ->set('newAlias', 'Pulley Frente')
        ->call('addAlias')
        ->assertHasNoErrors()
        ->set('search', 'pulley frente')
        ->assertSee('Puxar para baixo');

    $page->call('removeAlias', ExerciseAlias::firstOrFail()->id);

    expect(ExerciseAlias::count())->toBe(0);
});

it('refuses aliases for an exercise that does not exist', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::exercises.index')->call('openAliases', 'api:nao-existe')->assertNotFound();
});

it('deletes a custom exercise with its aliases', function () {
    $this->actingAs(User::factory()->create());
    $exercise = CustomExercise::create(['name' => 'Remada no TRX', 'primary_muscles' => [], 'aux_muscles' => []]);
    ExerciseAlias::create(['exercise_key' => 'custom:'.$exercise->id, 'alias' => 'trx']);

    Livewire::test('pages::exercises.index')->call('delete', $exercise->id);

    expect(CustomExercise::count())->toBe(0)
        ->and(ExerciseAlias::count())->toBe(0);
});
