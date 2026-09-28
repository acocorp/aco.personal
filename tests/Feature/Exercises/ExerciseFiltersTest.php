<?php

use App\Enums\EquipmentFilter;
use App\Models\CustomExercise;
use App\Models\User;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronoGymApi();
    $this->actingAs($this->owner = User::factory()->create());
    CustomExercise::factory()->create(['team_id' => $this->owner->current_team_id, 'name' => 'Agachamento no banco']);
});

/**
 * @return list<string>
 */
function filteredNames(?EquipmentFilter $equipment = null, ?string $area = null): array
{
    return app(ExerciseCatalog::class)->search('', equipment: $equipment, area: $area)->pluck('name')->sort()->values()->all();
}

describe('catalog', function () {
    it('filters by equipment, with barbells counting as free weights', function () {
        expect(filteredNames(EquipmentFilter::Free))->toBe(['Agachamento com barra', 'Levantamento terra'])
            ->and(filteredNames(EquipmentFilter::Machine))->toBe(['Extensões de pernas'])
            ->and(filteredNames(EquipmentFilter::Cable))->toBe(['Puxar para baixo'])
            ->and(filteredNames(EquipmentFilter::Band))->toBe([]);
    });

    it('filters by the area the main muscles work, custom exercises included', function () {
        expect(filteredNames(area: 'quads'))->toBe(['Agachamento com barra', 'Agachamento no banco', 'Extensões de pernas'])
            ->and(filteredNames(area: 'lowerback'))->toBe(['Levantamento terra']);
    });

    it('combines both filters', function () {
        expect(filteredNames(EquipmentFilter::Free, 'quads'))->toBe(['Agachamento com barra']);
    });
});

describe('exercises page', function () {
    it('filters by equipment from the select', function () {
        Livewire::test('pages::exercises.index')
            ->set('equipmentFilter', 'maquina')
            ->assertSee('Extensões de pernas')
            ->assertDontSee('Puxar para baixo');
    });

    it('picks an area on the body map, lights it, and clears it on a second click', function () {
        Livewire::test('pages::exercises.index')
            ->assertSeeHtml('data-region="lats"')
            ->call('toggleArea', 'lats')
            ->assertSet('area', 'lats')
            ->assertSee('Puxar para baixo')
            ->assertDontSee('Extensões de pernas')
            ->assertSeeHtml('--m-lats:var(--bm-primary)')
            ->call('toggleArea', 'lats')
            ->assertSet('area', '')
            ->assertSee('Your custom exercises');
    });

    it('ignores unknown areas, also from the URL', function () {
        Livewire::test('pages::exercises.index')
            ->call('toggleArea', 'nope')
            ->assertSet('area', '')
            ->set('area', 'x:red;background:url(evil)')
            ->assertDontSeeHtml('background:url(evil)')
            ->assertSee('Puxar para baixo');
    });

    it('starts over from the first page when a filter changes', function () {
        Livewire::test('pages::exercises.index')
            ->set('search', 'a')
            ->call('showMore')
            ->assertSet('limit', ExerciseCatalog::DEFAULT_LIMIT * 2)
            ->set('equipmentFilter', 'livre')
            ->assertSet('limit', ExerciseCatalog::DEFAULT_LIMIT);
    });
});
