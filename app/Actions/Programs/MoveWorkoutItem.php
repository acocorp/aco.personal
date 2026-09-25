<?php

namespace App\Actions\Programs;

use App\Models\Workout;
use App\Models\WorkoutItem;
use Illuminate\Support\Facades\DB;

class MoveWorkoutItem
{
    /**
     * Move an item to a zero-based position and renumber the rest.
     */
    public function handle(Workout $workout, int $itemId, int $position): void
    {
        DB::transaction(function () use ($workout, $itemId, $position) {
            $ids = $workout->items()->lockForUpdate()->pluck('id');

            if (! $ids->contains($itemId)) {
                return;
            }

            $ordered = $ids->reject(fn (int $id) => $id === $itemId)->values();
            $ordered->splice(max(0, min($position, $ordered->count())), 0, [$itemId]);

            $ordered->each(fn (int $id, int $index) => WorkoutItem::whereKey($id)->update(['position' => $index]));
        });
    }
}
