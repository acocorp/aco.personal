<?php

use App\Actions\Exercises\SummarizeExerciseUsage;
use App\Actions\Sessions\LogWorkoutSession;
use App\Enums\ExerciseLevel;
use App\Enums\ExerciseMechanic;
use App\Models\CustomExercise;
use App\Models\Student;
use App\Models\User;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create());
    $this->student = Student::factory()->ownedBy($this->owner)->create();
});

/**
 * Logs a session of the student in which each given exercise was done, or skipped when false.
 *
 * @param  array<string, bool>  $exercises  exercise key => done
 */
function logUsage(User $actor, Student $student, string $on, array $exercises): void
{
    app(LogWorkoutSession::class)->handle($actor, $student, null, [
        'performedOn' => $on,
        'status' => 'done',
        'items' => collect($exercises)->map(fn (bool $done, string $key) => [
            'workoutItemId' => null, 'exerciseKey' => $key, 'exerciseName' => $key,
            'done' => $done, 'sets' => 3, 'reps' => '10', 'loadKg' => null,
        ])->values()->all(),
    ]);
}

describe('catalog', function () {
    it('filters by mechanic and level, leaving untagged exercises out', function () {
        $names = fn (array $mechanics = [], array $levels = []) => app(ExerciseCatalog::class)
            ->search('', mechanics: $mechanics, levels: $levels)->pluck('name')->sort()->values()->all();

        expect($names([ExerciseMechanic::Compound]))->toBe(['Agachamento com barra', 'Puxar para baixo'])
            ->and($names([ExerciseMechanic::Compound, ExerciseMechanic::Isolation]))->toBe(['Agachamento com barra', 'Extensões de pernas', 'Puxar para baixo'])
            ->and($names(levels: [ExerciseLevel::Intermediate]))->toBe(['Agachamento com barra'])
            ->and($names([ExerciseMechanic::Compound], [ExerciseLevel::Beginner]))->toBe(['Puxar para baixo']);
    });

    it('ranks popular exercises first among equally relevant ones', function () {
        $first = fn (array $popularity) => app(ExerciseCatalog::class)->search('', popularity: $popularity)->first()->name;

        expect($first(['api:stiff-legged-deadlift' => 5, 'api:lat-pulldown' => 2]))->toBe('Levantamento terra')
            ->and($first(['api:lat-pulldown' => 9]))->toBe('Puxar para baixo');
    });
});

describe('usage', function () {
    it('counts the times each exercise was done by the team, and the last day', function () {
        logUsage($this->owner, $this->student, '2026-09-20', ['api:lat-pulldown' => true, 'api:barbell-squat' => true]);
        logUsage($this->owner, $this->student, '2026-09-25', ['api:lat-pulldown' => true, 'api:barbell-squat' => false]);

        $other = User::factory()->create();
        logUsage($other, Student::factory()->ownedBy($other)->create(), '2026-09-27', ['api:lat-pulldown' => true]);

        $usage = app(SummarizeExerciseUsage::class)->handle();

        expect($usage->keys()->sort()->values()->all())->toBe(['api:barbell-squat', 'api:lat-pulldown'])
            ->and($usage['api:lat-pulldown']['uses'])->toBe(2)
            ->and($usage['api:lat-pulldown']['last']->toDateString())->toBe('2026-09-25')
            ->and($usage['api:barbell-squat']['uses'])->toBe(1)
            ->and($usage['api:barbell-squat']['last']->toDateString())->toBe('2026-09-20');
    });

    it('shows the uses on the page and sorts by them', function () {
        logUsage($this->owner, $this->student, now()->subDay()->toDateString(), ['api:stiff-legged-deadlift' => true]);
        logUsage($this->owner, $this->student, now()->toDateString(), ['api:stiff-legged-deadlift' => true]);

        // After an update the response is JSON, where accented names are escaped: plain names only.
        Livewire::test('pages::exercises.index')
            ->assertSee(['2 uses', 'Last: today', 'Not used yet'])
            ->set('search', 'a')
            ->set('sort', 'used')
            ->assertSeeInOrder(['Levantamento terra', 'Puxar para baixo'])
            ->set('sort', 'name')
            ->assertSeeInOrder(['Agachamento com barra', 'Levantamento terra', 'Puxar para baixo']);
    });
});

describe('exercises page', function () {
    it('lists the whole catalog with the team custom exercises, and counts it', function () {
        CustomExercise::factory()->create(['team_id' => $this->owner->current_team_id, 'name' => 'Agachamento no banco']);

        Livewire::test('pages::exercises.index')
            ->assertSee(['Agachamento no banco', 'Puxar para baixo', 'Levantamento terra', '5 results']);
    });

    it('narrows by muscle group from the pills', function () {
        Livewire::test('pages::exercises.index')
            ->assertSeeHtml('data-test="group-costas"')
            ->set('group', 'pernas')
            ->assertSee(['Extensões de pernas', 'Agachamento com barra', '2 results'])
            ->assertDontSee('Puxar para baixo')
            ->set('group', 'nope')
            ->assertSee(['Puxar para baixo', '4 results']);
    });

    it('shows the active filters as chips, and removes one or all of them', function () {
        Livewire::test('pages::exercises.index')
            ->set('search', 'a')
            ->set('group', 'pernas')
            ->set('selectedAreas', ['quads'])
            ->set('equipmentFilters', ['livre', 'x'])
            ->set('mechanicFilters', ['composto'])
            ->set('levelFilters', ['intermediario'])
            ->assertSeeHtml('data-test="active-filters"')
            ->assertSee(['Quads', 'Free weights', 'Compound', 'Intermediate'])
            ->call('removeFilter', 'equipment', 'livre')
            ->assertSet('equipmentFilters', ['x'])
            ->call('removeFilter', 'nope', 'quads')
            ->assertSet('selectedAreas', ['quads'])
            ->call('clearFilters', 'nope')
            ->assertSet('search', 'a')
            ->assertSet('levelFilters', ['intermediario'])
            ->call('clearFilters', 'level')
            ->assertSet('levelFilters', [])
            ->assertSet('mechanicFilters', ['composto'])
            ->call('clearFilters')
            ->assertSet('group', '')
            ->assertSet('selectedAreas', [])
            ->assertSet('mechanicFilters', [])
            ->assertSet('search', 'a')
            ->assertDontSeeHtml('data-test="active-filters"');
    });

    it('ignores unknown filter values from the URL', function () {
        Livewire::test('pages::exercises.index')
            ->set('mechanicFilters', ['nope', ['nested']])
            ->set('levelFilters', ['nope'])
            ->set('sort', 'nope')
            ->assertSee('4 results')
            ->assertDontSeeHtml('data-test="active-filters"');
    });

    it('switches between the list and the grid', function () {
        Livewire::test('pages::exercises.index')
            ->assertDontSeeHtml('sm:grid-cols-2 xl:grid-cols-3')
            ->set('display', 'grid')
            ->assertSeeHtml('sm:grid-cols-2 xl:grid-cols-3')
            ->assertSee('Puxar para baixo');
    });
});
