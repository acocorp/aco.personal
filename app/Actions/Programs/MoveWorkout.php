<?php

namespace App\Actions\Programs;

use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Workout;
use Illuminate\Support\Facades\DB;

class MoveWorkout
{
    /**
     * Move a workout to a zero-based position among its siblings and renumber the rest.
     */
    public function handle(Program|ProgramTemplate $owner, int $workoutId, int $position): void
    {
        DB::transaction(function () use ($owner, $workoutId, $position) {
            $ids = $owner->workouts()->lockForUpdate()->pluck('id');

            if (! $ids->contains($workoutId)) {
                return;
            }

            $ordered = $ids->reject(fn (int $id) => $id === $workoutId)->values();
            $ordered->splice(max(0, min($position, $ordered->count())), 0, [$workoutId]);

            $ordered->each(fn (int $id, int $index) => Workout::whereKey($id)->update(['position' => $index]));
        });
    }
}
