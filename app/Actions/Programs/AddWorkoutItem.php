<?php

namespace App\Actions\Programs;

use App\Data\CatalogExercise;
use App\Models\Workout;
use App\Models\WorkoutItem;

class AddWorkoutItem
{
    public function handle(Workout $workout, CatalogExercise $exercise): WorkoutItem
    {
        return $workout->items()->create([
            'exercise_key' => $exercise->key(),
            'snapshot' => $exercise->toSnapshot(),
            'sets' => 3,
            'reps' => '10',
            'rest_seconds' => 60,
            'position' => (int) $workout->items()->max('position') + 1,
        ]);
    }
}
