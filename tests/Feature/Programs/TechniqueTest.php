<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CopyWorkouts;
use App\Actions\Programs\Create;
use App\Enums\Measure;
use App\Enums\Weekday;
use App\Models\Client;
use App\Models\Technique;
use App\Models\User;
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

function techniqueItem(Client $client): WorkoutItem
{
    $program = app(Create::class)->handle($client, ['name' => 'Hipertrofia', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);
    $workout = app(AddWorkout::class)->handle($program, 'Core', [Weekday::Monday]);

    return app(AddWorkoutItem::class)->handle($workout, app(ExerciseCatalog::class)->find('api:barbell-squat'));
}

it('ships the techniques with what each one is', function () {
    expect(Technique::ordered()->pluck('slug')->all())->toBe(['drop-set', 'rest-pause', 'piramide', 'isometria', 'cluster', 'excentrica'])
        ->and(Technique::ordered()->every(fn (Technique $technique) => filled($technique->description)))->toBeTrue();
});

it('reads a duration the way a coach writes it', function () {
    expect(Measure::duration(45))->toBe('45s')
        ->and(Measure::duration(120))->toBe('2min')
        ->and(Measure::duration(90))->toBe('1min30s');
});

it('sets an exercise by time and with a technique from its row', function () {
    $item = techniqueItem($this->client);
    $dropSet = Technique::query()->where('slug', 'drop-set')->firstOrFail();

    Livewire::test('pages::programs.workout-item', ['item' => $item])
        ->assertSeeHtml('data-test="techniques-info"')
        ->set('measure', 'time')
        ->set('seconds', 45)
        ->set('technique', (string) $dropSet->id)
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="item-technique"');

    $item = $item->fresh();

    expect($item->measure)->toBe(Measure::Time)
        ->and($item->seconds)->toBe(45)
        ->and($item->technique_id)->toBe($dropSet->id)
        ->and($item->prescription())->toBe('3 × 45s · 60 s rest');

    Livewire::test('pages::programs.workout-item', ['item' => $item])->set('technique', '')->assertHasNoErrors();

    expect($item->fresh()->technique_id)->toBeNull();
});

it('shows the technique and what it is to the client, and keeps both when the phase is copied', function () {
    $item = techniqueItem($this->client);
    $isometria = Technique::query()->where('slug', 'isometria')->firstOrFail();
    $item->update(['measure' => Measure::Time, 'seconds' => 60, 'technique_id' => $isometria->id]);
    $next = app(Create::class)->handle($this->client, ['name' => 'Hipertrofia 2', 'startsOn' => now()->addMonth()->toDateString(), 'validity' => 'days', 'days' => 30]);

    app(CopyWorkouts::class)->handle($item->workout->program, $next);

    $copy = $next->workouts()->firstOrFail()->items()->firstOrFail();

    expect($copy->only(['seconds', 'technique_id']))->toBe(['seconds' => 60, 'technique_id' => $isometria->id])
        ->and($copy->measure)->toBe(Measure::Time);

    $this->blade('<x-workout.exercise-list :items="$items" />', ['items' => $copy->workout->items()->get()])
        ->assertSee(['Isometria', $isometria->description, '3 × 1min']);
});
