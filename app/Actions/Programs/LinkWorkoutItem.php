<?php

namespace App\Actions\Programs;

use App\Models\Workout;
use App\Models\WorkoutItem;

class LinkWorkoutItem
{
    public function handle(Workout $workout, int $itemId, bool $linked): void
    {
        $ids = $workout->items()->pluck('id');
        $index = $ids->search($itemId);

        if ($index === false || ($linked && $index === $ids->count() - 1)) {
            return;
        }

        WorkoutItem::whereKey($itemId)->update(['linked' => $linked]);
    }
}
