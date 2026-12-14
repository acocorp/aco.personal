<?php

namespace App\Actions\Programs;

use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Workout;
use App\Models\WorkoutItem;

class CopyWorkouts
{
    public function handle(Program|ProgramTemplate $from, Program|ProgramTemplate $to): void
    {
        $from->workouts()->with('items')->get()->each(function (Workout $workout) use ($to) {
            $copy = $to->workouts()->create($workout->only(['label', 'name', 'weekdays', 'position']));

            $copy->items()->createMany($workout->items->map(fn (WorkoutItem $item) => $item->only([
                'exercise_key', 'snapshot', 'sets', 'reps', 'load', 'rest_seconds', 'notes', 'position', 'linked', 'measure', 'seconds', 'technique_id',
            ]))->all());
        });
    }
}
