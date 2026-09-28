<?php

use App\Enums\EquipmentFilter;
use App\Models\CustomExercise;
use App\Models\User;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create());
    CustomExercise::factory()->create(['team_id' => $this->owner->current_team_id, 'name' => 'Agachamento no banco']);
});

/**
 * @param  list<string>  $areas
 * @return list<string>
 */
function filteredNames(?EquipmentFilter $equipment = null, array $areas = []): array
{
    return app(ExerciseCatalog::class)->search('', equipment: $equipment ? [$equipment] : [], areas: $areas)->pluck('name')->sort()->values()->all();
}

describe('catalog', function () {
    it('filters by equipment, with barbells counting as free weights', function () {
        expect(filteredNames(EquipmentFilter::Free))->toBe(['Agachamento com barra', 'Levantamento terra'])
            ->and(filteredNames(EquipmentFilter::Machine))->toBe(['Extensões de pernas'])
            ->and(filteredNames(EquipmentFilter::Cable))->toBe(['Puxar para baixo'])
            ->and(filteredNames(EquipmentFilter::Band))->toBe([]);
    });

    it('filters by the area the main muscles work, custom exercises included', function () {
        expect(filteredNames(areas: ['quads']))->toBe(['Agachamento com barra', 'Agachamento no banco', 'Extensões de pernas'])
            ->and(filteredNames(areas: ['lowerback']))->toBe(['Levantamento terra']);
    });

    it('shows the exercises that work any of the picked areas', function () {
        expect(filteredNames(areas: ['quads', 'lowerback']))
            ->toBe(['Agachamento com barra', 'Agachamento no banco', 'Extensões de pernas', 'Levantamento terra']);
    });

    it('combines both filters', function () {
        expect(filteredNames(EquipmentFilter::Free, ['quads']))->toBe(['Agachamento com barra']);
    });
});

describe('exercises page', function () {
    it('filters by equipment from the panel', function () {
        Livewire::test('pages::exercises.index')
            ->set('equipmentFilters', ['maquina'])
            ->assertSee('Extensões de pernas')
            ->assertDontSee('Puxar para baixo');
    });

    it('picks areas on the body map, lights them, and takes each out on a second click', function () {
        Livewire::test('pages::exercises.index')
            ->assertSeeHtml('data-region="lats"')
            ->call('toggleArea', 'lats')
            ->assertSet('selectedAreas', ['lats'])
            ->assertSee('Puxar para baixo')
            ->assertDontSee('Extensões de pernas')
            ->assertSeeHtml('--m-lats:var(--bm-primary)')
            ->call('toggleArea', 'quads')
            ->assertSet('selectedAreas', ['lats', 'quads'])
            ->assertSee(['Puxar para baixo', 'Extensões de pernas'])
            ->assertSeeHtml('--m-quads:var(--bm-primary)')
            ->call('toggleArea', 'lats')
            ->assertSet('selectedAreas', ['quads'])
            ->assertDontSee('Puxar para baixo')
            ->call('toggleArea', 'quads')
            ->assertSet('selectedAreas', [])
            ->assertSee(['Puxar para baixo', 'Extensões de pernas']);
    });

    it('opens the body map on the back when every picked area is drawn only there', function () {
        Livewire::test('pages::exercises.index')
            ->assertSeeHtml('data-start-back="0"')
            ->set('selectedAreas', ['lats', 'glutes'])
            ->assertSeeHtml('data-start-back="1"')
            ->set('selectedAreas', ['lats', 'chest'])
            ->assertSeeHtml('data-start-back="0"');
    });

    it('picks areas from the panel checkboxes too', function () {
        Livewire::test('pages::exercises.index')
            ->set('selectedAreas', ['lowerback', 'lats'])
            ->assertSee(['Levantamento terra', 'Puxar para baixo'])
            ->assertDontSee('Extensões de pernas');
    });

    it('ignores unknown areas, also from the URL', function () {
        Livewire::test('pages::exercises.index')
            ->call('toggleArea', 'nope')
            ->assertSet('selectedAreas', [])
            ->set('selectedAreas', ['lats', 'x:red;background:url(evil)', ['nested']])
            ->assertDontSeeHtml('background:url(evil)')
            ->assertSee('Puxar para baixo')
            ->call('toggleArea', 'quads')
            ->assertSet('selectedAreas', ['lats', 'quads']);
    });

    it('starts over from the first page when a filter changes', function () {
        Livewire::test('pages::exercises.index')
            ->set('search', 'a')
            ->call('showMore')
            ->assertSet('limit', ExerciseCatalog::DEFAULT_LIMIT * 2)
            ->set('equipmentFilters', ['livre'])
            ->assertSet('limit', ExerciseCatalog::DEFAULT_LIMIT);
    });
});
