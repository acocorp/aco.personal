<?php

namespace App\Actions\Programs;

use App\Models\Program;
use App\Models\Workout;
use InvalidArgumentException;

class AddWorkout
{
    /**
     * Add the next workout letter: A, B, C... up to Z.
     */
    public function handle(Program $program): Workout
    {
        $labels = $program->workouts()->pluck('label');
        $next = collect(range('A', 'Z'))->first(fn (string $letter) => ! $labels->contains($letter));

        if ($next === null) {
            throw new InvalidArgumentException('A program can have at most 26 workouts.');
        }

        return $program->workouts()->create([
            'label' => $next,
            'position' => (int) $program->workouts()->max('position') + 1,
        ]);
    }
}
