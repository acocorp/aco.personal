<?php

namespace App\Actions\Programs;

use App\Models\Workout;
use App\Models\WorkoutItem;
use Illuminate\Support\Facades\DB;

class RemoveWorkoutItem
{
    public function handle(Workout $workout, int $itemId): void
    {
        DB::transaction(function () use ($workout, $itemId) {
            $items = $workout->items()->lockForUpdate()->get(['id', 'linked'])->values();
            $index = $items->search(fn (WorkoutItem $item) => $item->id === $itemId);

            if ($index === false) {
                return;
            }

            $previous = $index > 0 ? $items[$index - 1] : null;

            if ($previous?->linked && ! $items[$index]->linked) {
                WorkoutItem::whereKey($previous->id)->update(['linked' => false]);
            }

            WorkoutItem::whereKey($itemId)->delete();
        });
    }
}
