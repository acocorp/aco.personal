<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Actions\Sessions\LogWorkoutSession;
use App\Data\CatalogExercise;
use App\Enums\Weekday;
use App\Models\ExerciseAlias;
use App\Models\ExerciseFavorite;
use App\Models\SessionItemLog;
use App\Models\Student;
use App\Models\User;
use App\Models\WorkoutItem;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create());
});

/**
 * A workout item, a logged session, a favorite and two aliases, all saved
 * before the catalog merged "wide-grip-lat-pulldown" into "lat-pulldown".
 * The personal had also favorited and aliased the kept exercise.
 */
function storeKeysOfMergedExercise(User $owner): void
{
    $student = Student::factory()->ownedBy($owner)->create();
    $program = app(CreateProgram::class)->handle($student, ['name' => 'Hipertrofia', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);
    $workout = app(AddWorkout::class)->handle($program, 'Costas', Weekday::Monday);

    app(AddWorkoutItem::class)->handle($workout, CatalogExercise::fromSnapshot([
        'source' => CatalogExercise::SOURCE_API, 'ref' => 'wide-grip-lat-pulldown', 'name' => 'Puxada frontal aberta',
    ]));

    app(LogWorkoutSession::class)->handle($owner, $student, null, [
        'performedOn' => now()->toDateString(),
        'status' => 'done',
        'items' => [[
            'workoutItemId' => null, 'exerciseKey' => 'api:wide-grip-lat-pulldown', 'exerciseName' => 'Puxada frontal aberta',
            'done' => true, 'sets' => 3, 'reps' => '10', 'loadKg' => 40.0,
        ]],
    ]);

    ExerciseFavorite::create(['user_id' => $owner->id, 'exercise_key' => 'api:wide-grip-lat-pulldown']);
    ExerciseFavorite::create(['user_id' => $owner->id, 'exercise_key' => 'api:lat-pulldown']);
    ExerciseAlias::create(['exercise_key' => 'api:wide-grip-lat-pulldown', 'alias' => 'puxada aberta']);
    ExerciseAlias::create(['exercise_key' => 'api:wide-grip-lat-pulldown', 'alias' => 'pulley']);
    ExerciseAlias::create(['exercise_key' => 'api:lat-pulldown', 'alias' => 'pulley']);
}

describe('merged exercises', function () {
    it('finds an exercise by a slug the catalog merged into another', function () {
        $catalog = app(ExerciseCatalog::class);

        expect($catalog->find('api:wide-grip-lat-pulldown')?->ref)->toBe('lat-pulldown')
            ->and($catalog->find('api:lat-pulldown')?->ref)->toBe('lat-pulldown')
            ->and($catalog->find('api:nope'))->toBeNull();
    });

    it('points stored keys at the exercise the catalog kept, once per favorite and alias', function () {
        storeKeysOfMergedExercise($this->owner);

        $this->artisan('catalog:remap')->assertSuccessful();

        $item = WorkoutItem::query()->sole();

        expect($item->exercise_key)->toBe('api:lat-pulldown')
            ->and($item->snapshot['ref'])->toBe('lat-pulldown')
            ->and(SessionItemLog::query()->pluck('exercise_key')->all())->toBe(['api:lat-pulldown'])
            ->and(ExerciseFavorite::query()->pluck('exercise_key')->all())->toBe(['api:lat-pulldown'])
            ->and(ExerciseAlias::query()->orderBy('alias')->get(['exercise_key', 'alias'])->toArray())->toBe([
                ['exercise_key' => 'api:lat-pulldown', 'alias' => 'pulley'],
                ['exercise_key' => 'api:lat-pulldown', 'alias' => 'puxada aberta'],
            ]);

        $this->artisan('catalog:remap')->assertSuccessful();

        expect(WorkoutItem::query()->sole()->exercise_key)->toBe('api:lat-pulldown');
    });

    it('saves nothing on a dry run', function () {
        storeKeysOfMergedExercise($this->owner);

        $this->artisan('catalog:remap --dry-run')->assertSuccessful();

        expect(WorkoutItem::query()->sole()->exercise_key)->toBe('api:wide-grip-lat-pulldown')
            ->and(ExerciseFavorite::query()->count())->toBe(2);
    });
});
