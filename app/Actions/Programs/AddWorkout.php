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
     * @param  list<Weekday>  $weekdays
     */
    public function handle(Program|ProgramTemplate $program, ?string $name = null, array $weekdays = []): Workout
    {
        $labels = $program->workouts()->pluck('label');
        $next = collect(range('A', 'Z'))->first(fn (string $letter) => ! $labels->contains($letter));

        if ($next === null) {
            throw new InvalidArgumentException('A program can have at most 26 workouts.');
        }

        return $program->workouts()->create([
            'label' => $next,
            'name' => blank($name) ? null : trim($name),
            'weekdays' => $weekdays,
            'position' => (int) $program->workouts()->max('position') + 1,
        ]);
    }
}
