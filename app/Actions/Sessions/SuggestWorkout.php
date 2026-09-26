<?php

namespace App\Actions\Sessions;

use App\Models\Program;
use App\Models\Workout;

class SuggestWorkout
{
    /**
     * The workout that follows the last one logged in this program (A, B, C, A...),
     * or the first workout when nothing was logged yet.
     */
    public function handle(Program $program): ?Workout
    {
        $workouts = $program->workouts()->get();

        if ($workouts->isEmpty()) {
            return null;
        }

        $lastId = $program->student?->sessions()->whereIn('workout_id', $workouts->pluck('id'))->value('workout_id');
        $index = $workouts->search(fn (Workout $workout) => $workout->id === $lastId);

        return $index === false ? $workouts->first() : $workouts->get(($index + 1) % $workouts->count());
    }
}
