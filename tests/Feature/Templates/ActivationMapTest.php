<?php

use App\Actions\Programs\SummarizeActivation;
use App\Data\CatalogExercise;
use Illuminate\Support\Facades\Blade;

function gymExercise(string $name, array $primary, array $aux = []): CatalogExercise
{
    $muscles = fn (array $slugs) => array_map(fn (string $slug) => ['slug' => $slug, 'name' => $slug, 'group' => 'x'], $slugs);

    return new CatalogExercise(CatalogExercise::SOURCE_API, str($name)->slug()->toString(), $name, null, $muscles($primary), $muscles($aux));
}

/**
 * The chest and triceps workout from the product brief.
 *
 * @return list<CatalogExercise>
 */
function chestAndTriceps(): array
{
    return [
        gymExercise('Supino reto', ['peitoral-maior'], ['triceps-braquial', 'deltoide-anterior']),
        gymExercise('Supino inclinado', ['peitoral-maior'], ['deltoide-anterior', 'triceps-braquial']),
        gymExercise('Crucifixo', ['peitoral-maior']),
        gymExercise('Tríceps pulley', ['triceps-braquial']),
        gymExercise('Tríceps francês', ['triceps-braquial']),
    ];
}

it('counts one point per exercise for each area of its main muscles', function () {
    $activation = app(SummarizeActivation::class)->handle(chestAndTriceps());

    expect(array_keys($activation->regions))->toBe(['chest', 'triceps', 'front-shoulders'])
        ->and($activation->regions['chest']->primary)->toBe(['Supino reto', 'Supino inclinado', 'Crucifixo'])
        ->and($activation->regions['chest']->level())->toBe(3)
        ->and($activation->regions['triceps']->primary)->toBe(['Tríceps pulley', 'Tríceps francês'])
        ->and($activation->regions['triceps']->level())->toBe(2);
});

it('lists auxiliary muscles apart, without adding to the count', function () {
    $activation = app(SummarizeActivation::class)->handle(chestAndTriceps());

    expect($activation->regions['triceps']->secondary)->toBe(['Supino reto', 'Supino inclinado'])
        ->and(count($activation->regions['triceps']->primary))->toBe(2)
        ->and($activation->regions['front-shoulders']->primary)->toBe([])
        ->and($activation->regions['front-shoulders']->isSecondaryOnly())->toBeTrue()
        ->and($activation->regions['front-shoulders']->level())->toBe(0)
        ->and($activation->secondaryOnly())->toHaveCount(1);
});

it('shades by main count, caps at 3+, and gives auxiliary-only areas the faintest shade', function () {
    $activation = app(SummarizeActivation::class)->handle([
        ...chestAndTriceps(),
        gymExercise('Crossover', ['peitoral-maior']),
        gymExercise('Rosca', ['biceps-braquial']),
    ]);

    expect($activation->regions['chest']->level())->toBe(3)
        ->and($activation->style())->toContain('--m-chest:var(--am-3)')
        ->toContain('--m-triceps:var(--am-2)')
        ->toContain('--m-biceps:var(--am-1)')
        ->toContain('--m-front-shoulders:var(--am-secondary)')
        ->not->toContain('--m-quads');
});

it('names the focus: the top two areas, and a third tied with the second', function () {
    $focus = fn (array $exercises) => array_map(fn ($region) => $region->name, app(SummarizeActivation::class)->handle($exercises)->focus());

    expect($focus(chestAndTriceps()))->toBe(['Chest', 'Triceps'])
        ->and($focus([
            gymExercise('Supino', ['peitoral-maior']),
            gymExercise('Desenvolvimento', ['deltoides']),
        ]))->toBe(['Chest', 'Front shoulders', 'Rear shoulders'])
        ->and($focus([gymExercise('Sem músculo', [])]))->toBe([]);
});

it('counts an exercise once per area even when two of its muscles light it', function () {
    // "core" lights abs, obliques and lower back; "abdominais" lights abs again.
    $activation = app(SummarizeActivation::class)->handle([gymExercise('Prancha', ['core', 'abdominais'])]);

    expect($activation->regions['abdominals']->primary)->toBe(['Prancha'])
        ->and($activation->regions['obliques']->primary)->toBe(['Prancha'])
        ->and($activation->regions['lowerback']->primary)->toBe(['Prancha']);
});

it('draws the body map with the counts, the details of each area and the legend', function () {
    $html = Blade::render('<x-workout.activation-map :exercises="$exercises" />', ['exercises' => chestAndTriceps()]);

    expect($html)
        ->toContain('data-region="chest"')
        ->toContain('--m-chest:var(--am-3)')
        ->toContain('data-region-detail="chest"')
        ->toContain('Main activation in:')
        ->toContain('Supino inclinado')
        ->toContain('Auxiliary in:')
        ->toContain('3 · 3+ exercises')
        ->toContain('Auxiliary only');
});

it('says so when no exercise has muscles on record', function () {
    $html = Blade::render('<x-workout.activation-map :exercises="$exercises" />', ['exercises' => [gymExercise('Sem músculo', [])]]);

    expect($html)->toContain('No exercise with muscles on record yet.')
        ->not->toContain('data-test="activation-areas"');
});
