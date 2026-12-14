<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CopyWorkouts;
use App\Actions\Programs\Create;
use App\Data\Block;
use App\Enums\Weekday;
use App\Models\Client;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutItem;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeAcoApi();
    $this->actingAs($this->owner = User::factory()->create());
    $this->client = Client::factory()->assignedTo($this->owner)->create();
});

function supersetWorkout(Client $client): Workout
{
    $program = app(Create::class)->handle($client, ['name' => 'Hipertrofia', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);
    $workout = app(AddWorkout::class)->handle($program, 'Superiores', [Weekday::Monday]);
    $catalog = app(ExerciseCatalog::class);

    foreach (['api:lat-pulldown', 'api:leg-extensions', 'api:barbell-squat', 'api:stiff-legged-deadlift'] as $key) {
        app(AddWorkoutItem::class)->handle($workout, $catalog->find($key));
    }

    return $workout;
}

function supersetBuilder(Workout $workout)
{
    return Livewire::test('pages::workouts.show', ['client' => $workout->program->client, 'program' => $workout->program, 'workout' => $workout]);
}

/**
 * @return list<array{0: string, 1: bool}>
 */
function supersetState(Workout $workout): array
{
    return $workout->items()->get()->map(fn (WorkoutItem $item) => [$item->exercise_key, $item->linked])->all();
}

it('labels loose exercises by position and supersets by letter', function () {
    $items = collect([false, true, false, true, true, false])->map(fn (bool $linked) => new WorkoutItem(['linked' => $linked]));

    $labels = collect(Block::split($items))->flatMap(fn (Block $block) => array_map(fn (int $index) => $block->label($index), array_keys($block->items)))->all();

    expect($labels)->toBe(['1', 'A1', 'A2', 'B1', 'B2', 'B3']);
});

it('links two neighbours into a superset and unlinks them', function () {
    $workout = supersetWorkout($this->client);
    [$pulldown, $extensions] = $workout->items()->pluck('id')->all();

    supersetBuilder($workout)
        ->call('linkItem', $pulldown, true)
        ->assertSeeHtml('data-test="superset"')
        ->assertSee(['A1', 'A2'])
        ->assertSeeHtml('data-test="rest-in-block"');

    expect($workout->items()->pluck('linked')->all())->toBe([true, false, false, false]);

    supersetBuilder($workout)->call('linkItem', $pulldown, false)->assertDontSeeHtml('data-test="superset"');

    expect($workout->items()->pluck('linked')->all())->toBe([false, false, false, false]);
});

it('does not link the last exercise to nothing', function () {
    $workout = supersetWorkout($this->client);
    $last = $workout->items()->pluck('id')->last();

    supersetBuilder($workout)->call('linkItem', $last, true);

    expect($workout->items()->pluck('linked')->all())->toBe([false, false, false, false]);
});

it('keeps the superset when its exercises swap places, and drops an exercise dragged away', function () {
    $workout = supersetWorkout($this->client);
    [$pulldown, $extensions] = $workout->items()->pluck('id')->all();
    WorkoutItem::whereKey($pulldown)->update(['linked' => true]);

    supersetBuilder($workout)->call('moveItem', $extensions, 0);

    expect(supersetState($workout))->toBe([
        ['api:leg-extensions', true], ['api:lat-pulldown', false], ['api:barbell-squat', false], ['api:stiff-legged-deadlift', false],
    ]);

    supersetBuilder($workout)->call('moveItem', $extensions, 3);

    expect(supersetState($workout))->toBe([
        ['api:lat-pulldown', false], ['api:barbell-squat', false], ['api:stiff-legged-deadlift', false], ['api:leg-extensions', false],
    ]);
});

it('takes an exercise dropped in the middle of a superset into it', function () {
    $workout = supersetWorkout($this->client);
    [$pulldown, , , $deadlift] = $workout->items()->pluck('id')->all();
    WorkoutItem::whereKey($pulldown)->update(['linked' => true]);

    supersetBuilder($workout)->call('moveItem', $deadlift, 1);

    expect(supersetState($workout))->toBe([
        ['api:lat-pulldown', true], ['api:stiff-legged-deadlift', true], ['api:leg-extensions', false], ['api:barbell-squat', false],
    ]);
});

it('closes the superset when its last exercise is removed', function () {
    $workout = supersetWorkout($this->client);
    [$pulldown, $extensions] = $workout->items()->pluck('id')->all();
    WorkoutItem::whereKey($pulldown)->update(['linked' => true]);

    supersetBuilder($workout)->call('removeItem', $extensions);

    expect(supersetState($workout))->toBe([
        ['api:lat-pulldown', false], ['api:barbell-squat', false], ['api:stiff-legged-deadlift', false],
    ]);
});

it('copies supersets with the phase and shows them to the client', function () {
    $workout = supersetWorkout($this->client);
    WorkoutItem::whereKey($workout->items()->value('id'))->update(['linked' => true]);
    $next = app(Create::class)->handle($this->client, ['name' => 'Hipertrofia 2', 'startsOn' => now()->addMonth()->toDateString(), 'validity' => 'days', 'days' => 30]);

    app(CopyWorkouts::class)->handle($workout->program, $next);

    $copy = $next->workouts()->firstOrFail();

    expect($copy->items()->pluck('linked')->all())->toBe([true, false, false, false]);

    $this->blade('<x-workout.exercise-list :items="$items" />', ['items' => $copy->items()->get()])
        ->assertSee('Superset')
        ->assertSeeInOrder(['A1', 'Puxar para baixo', 'A2', 'Extensões de pernas', '2', 'Agachamento com barra']);
});
