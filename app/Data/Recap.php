<?php

namespace App\Data;

use App\Enums\Feeling;
use App\Models\SessionItemLog;
use App\Models\WorkoutItem;
use App\Models\WorkoutSession;
use Closure;
use Illuminate\Support\Collection;

/**
 * @phpstan-type Result array{done: bool, line: string, sets: list<string>, feeling: ?Feeling, gain: ?float, note: ?string}
 * @phpstan-type Row array{name: string, exercise: ?CatalogExercise, label: string, place: ?string, summary: ?string, technique: ?string, done: bool, line: string, sets: list<string>, feeling: ?Feeling, gain: ?float, note: ?string}
 */
final class Recap
{
    /**
     * @param  Collection<string, SessionItemLog>  $last
     * @return list<Row>
     */
    public static function training(Sequence $sequence, Collection $last): array
    {
        return self::rows($sequence->blocks, function (WorkoutItem $item) use ($sequence, $last) {
            $top = $sequence->top($item);
            $before = $last->get($item->exercise_key)?->load_kg;
            $note = $sequence->log[$item->id]['note'] ?? null;

            return [
                'done' => $sequence->done($item) > 0,
                'line' => $sequence->summary($item),
                'sets' => $sequence->lines($item),
                'feeling' => Feeling::tryFrom((string) ($sequence->log[$item->id]['feeling'] ?? '')),
                'gain' => $top !== null && $before !== null ? $top - (float) $before : null,
                'note' => blank($note) ? null : (string) $note,
            ];
        });
    }

    /**
     * @param  Collection<int, WorkoutItem>  $items
     * @return list<Row>
     */
    public static function session(WorkoutSession $session, Collection $items): array
    {
        $logs = $session->items->keyBy('workout_item_id');

        $rows = self::rows(Block::split($items), function (WorkoutItem $item) use ($logs) {
            $log = $logs->get($item->id);

            return self::logged($log);
        });

        $session->items
            ->reject(fn (SessionItemLog $log) => $items->contains('id', $log->workout_item_id))
            ->each(function (SessionItemLog $log) use (&$rows) {
                $rows[] = ['name' => $log->exercise_name, 'exercise' => null, 'label' => (string) (count($rows) + 1), 'place' => null, 'summary' => null, 'technique' => null, ...self::logged($log)];
            });

        return $rows;
    }

    /**
     * @return Result
     */
    private static function logged(?SessionItemLog $log): array
    {
        return [
            'done' => (bool) $log?->done,
            'line' => $log?->summary() ?? '',
            'sets' => $log ? array_values($log->sets->map->summary()->all()) : [],
            'feeling' => $log?->feeling,
            'gain' => null,
            'note' => $log?->note,
        ];
    }

    /**
     * @param  list<Block>  $blocks
     * @param  Closure(WorkoutItem): Result  $result
     * @return list<Row>
     */
    private static function rows(array $blocks, Closure $result): array
    {
        $rows = [];

        foreach ($blocks as $block) {
            foreach ($block->items as $index => $item) {
                $rows[] = [
                    'name' => $item->exercise()->name,
                    'exercise' => $item->exercise(),
                    'label' => $block->label($index),
                    'place' => $block->place($index),
                    'summary' => $block->superset() ? trans_choice(':count exercise|:count exercises', count($block->items)) : null,
                    'technique' => $item->technique?->name,
                    ...$result($item),
                ];
            }
        }

        return $rows;
    }
}
