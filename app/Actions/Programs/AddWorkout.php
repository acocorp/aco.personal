<?php

namespace App\Actions\Programs;

use App\Enums\Weekday;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Workout;
use InvalidArgumentException;

class AddWorkout
{
    /**
     * Add a workout at the end of the phase or template, named by the personal and
     * optionally planned for a weekday. It gets the next free internal letter, A to Z.
     */
    public function handle(Program|ProgramTemplate $program, ?string $name = null, ?Weekday $weekday = null): Workout
    {
        $labels = $program->workouts()->pluck('label');
        $next = collect(range('A', 'Z'))->first(fn (string $letter) => ! $labels->contains($letter));

        if ($next === null) {
            throw new InvalidArgumentException('A program can have at most 26 workouts.');
        }

        return $program->workouts()->create([
            'label' => $next,
            'name' => blank($name) ? null : trim($name),
            'weekday' => $weekday,
            'position' => (int) $program->workouts()->max('position') + 1,
        ]);
    }
}
