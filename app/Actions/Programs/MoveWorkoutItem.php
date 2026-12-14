<?php

namespace App\Actions\Programs;

use App\Models\Workout;
use App\Models\WorkoutItem;
use Illuminate\Support\Facades\DB;

class MoveWorkoutItem
{
    public function handle(Workout $workout, int $itemId, int $position): void
    {
        DB::transaction(function () use ($workout, $itemId, $position) {
            $items = $workout->items()->lockForUpdate()->get(['id', 'linked']);
            $moved = $items->firstWhere('id', $itemId);

            if ($moved === null) {
                return;
            }

            $blocks = $this->blocks($items);
            $ordered = $items->reject(fn (WorkoutItem $item) => $item->id === $itemId)->values();
            $at = max(0, min($position, $ordered->count()));
            $before = $at > 0 ? $blocks[$ordered[$at - 1]->id] : null;
            $after = $at < $ordered->count() ? $blocks[$ordered[$at]->id] : null;
            $own = $blocks[$itemId];

            $blocks[$itemId] = match (true) {
                $before === $own, $after === $own => $own,
                $before !== null && $before === $after => $before,
                default => -1,
            };

            $ordered->splice($at, 0, [$moved]);

            $ordered->values()->each(function (WorkoutItem $item, int $index) use ($ordered, $blocks) {
                $next = $ordered->get($index + 1);

                WorkoutItem::whereKey($item->id)->update([
                    'position' => $index,
                    'linked' => $next !== null && $blocks[$next->id] === $blocks[$item->id],
                ]);
            });
        });
    }

    /**
     * @param  iterable<WorkoutItem>  $items
     * @return array<int, int>
     */
    private function blocks(iterable $items): array
    {
        $blocks = [];
        $block = 0;

        foreach ($items as $item) {
            $blocks[$item->id] = $block;

            if (! $item->linked) {
                $block++;
            }
        }

        return $blocks;
    }
}
