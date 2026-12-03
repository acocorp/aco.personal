<?php

namespace App\Actions\Programs;

use App\Enums\Weekday;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Workout;
use InvalidArgumentException;

class AddWorkout
{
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
