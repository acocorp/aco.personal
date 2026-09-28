<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Data\CatalogExercise;
use App\Models\CustomExercise;
use App\Models\Student;
use App\Models\User;
use App\Services\BodyMap;
use App\Services\ExerciseCatalog;
use App\Services\KronofitGymApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create());
});

describe('pictures', function () {
    it('keeps the still image for lists and the GIF for the large view', function (string $key, ?string $thumbnail, ?string $animation) {
        $exercise = app(ExerciseCatalog::class)->find($key);

        expect($exercise->thumbnailUrl())->toBe($thumbnail)
            ->and($exercise->animationUrl())->toBe($animation);
    })->with([
        'both' => ['api:lat-pulldown', 'https://cdn.test/images/lat-pulldown.jpg', 'https://cdn.test/gifs/lat-pulldown.gif'],
        'only a GIF' => ['api:barbell-squat', 'https://cdn.test/gifs/barbell-squat.gif', 'https://cdn.test/gifs/barbell-squat.gif'],
        'only an image' => ['api:leg-extensions', 'https://cdn.test/images/leg-extensions.jpg', 'https://cdn.test/images/leg-extensions.jpg'],
        'none' => ['api:stiff-legged-deadlift', null, null],
    ]);

    it('looks pictures up live, so a workout saved before them shows the current ones', function () {
        $old = app(KronofitGymApi::class)->exercises()->firstWhere('ref', 'lat-pulldown')->toSnapshot();
        unset($old['image_url'], $old['gif_url']);

        expect(app(ExerciseCatalog::class)->thumbnailFor(CatalogExercise::fromSnapshot($old)))
            ->toBe('https://cdn.test/images/lat-pulldown.jpg');
    });

    it('has no pictures for custom exercises', function () {
        $custom = CustomExercise::factory()->create()->toCatalogExercise();

        expect(app(ExerciseCatalog::class)->thumbnailFor($custom))->toBeNull()
            ->and(app(ExerciseCatalog::class)->animationFor($custom))->toBeNull();
    });
});

describe('body map', function () {
    it('lights the main muscles and, apart, the auxiliary ones not already lit', function () {
        $regions = BodyMap::regions(
            [['slug' => 'deltoides'], ['slug' => 'triceps-braquial']],
            [['slug' => 'deltoide-anterior'], ['slug' => 'trapezio'], ['slug' => 'unknown']],
        );

        expect($regions)->toBe([
            'primary' => ['front-shoulders', 'rear-shoulders', 'triceps'],
            'secondary' => ['traps', 'traps-middle'],
        ])->and(BodyMap::style($regions))
            ->toContain('--m-triceps:var(--bm-primary)')
            ->toContain('--m-traps:var(--bm-secondary)');
    });

    it('maps muscles only onto drawn regions, and reaches every drawn region', function () {
        preg_match_all('/var\(--m-([a-z-]+),/', file_get_contents(public_path(BodyMap::SPRITE)), $matches);
        $drawn = collect($matches[1])->unique()->sort()->values()->all();
        $mapped = collect(BodyMap::REGIONS)->flatten()->unique()->sort()->values()->all();

        expect($mapped)->toBe($drawn);
    });

    it('points at a versioned, same-origin drawing', function () {
        expect(BodyMap::spriteUrl())->toMatch('#^/images/body-map\.svg\?v=[0-9a-f]{8}$#');
    });
});

describe('preview', function () {
    it('opens with the GIF, the body map, the muscles and the equipment', function () {
        Livewire::test('exercise-preview')
            ->dispatch('show-exercise', key: 'api:barbell-squat')
            ->assertSee('Agachamento com barra')
            ->assertSeeHtml('src="https://cdn.test/gifs/barbell-squat.gif"')
            ->assertSeeHtml('--m-quads:var(--bm-primary)')
            ->assertSeeHtml('--m-lowerback:var(--bm-secondary)')
            ->assertSee('Quadríceps')
            ->assertSee('Barra');
    });

    it('says when an exercise has no picture yet', function () {
        Livewire::test('exercise-preview')
            ->dispatch('show-exercise', key: 'api:stiff-legged-deadlift')
            ->assertSee('No reference picture for this exercise yet.');
    });

    it('stays closed for an unknown exercise', function () {
        Livewire::test('exercise-preview')
            ->dispatch('show-exercise', key: 'api:nope')
            ->assertDontSeeHtml('data-test="exercise-preview"');
    });
});

describe('where exercises show', function () {
    it('shows the picture and the body map in the workout editor', function () {
        $student = Student::factory()->ownedBy($this->owner)->create();
        $program = app(CreateProgram::class)->handle($student, ['name' => 'Hipertrofia', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);
        $workout = app(AddWorkout::class)->handle($program, 'Superiores');
        app(AddWorkoutItem::class)->handle($workout, app(ExerciseCatalog::class)->find('api:lat-pulldown'));
        app(AddWorkoutItem::class)->handle($workout, app(ExerciseCatalog::class)->find('api:stiff-legged-deadlift'));

        $this->get(route('workouts.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $student->ulid, 'program' => $program->ulid, 'workout' => $workout->id]))
            ->assertOk()
            ->assertSeeHtml('src="https://cdn.test/images/lat-pulldown.jpg"')
            ->assertSeeHtml('aria-label="See Levantamento terra"')
            ->assertSeeHtml('--m-lats:var(--bm-primary)')
            ->assertSeeHtml('--m-lowerback:var(--bm-primary)');
    });

    it('shows pictures on the exercises page', function () {
        Livewire::test('pages::exercises.index')
            ->set('search', 'puxar')
            ->assertSeeHtml('src="https://cdn.test/images/lat-pulldown.jpg"')
            ->assertSeeHtml('data-test="body-map"');
    });
});
