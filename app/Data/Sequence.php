<?php

namespace App\Data;

use App\Actions\Sessions\ParseLoad;
use App\Enums\Measure;
use App\Models\SessionItemLog;
use App\Models\SessionSet;
use App\Models\WorkoutItem;

readonly class Sequence
{
    /**
     * @param  list<Block>  $blocks
     * @param  array<int|string, array{sets: list<array{kg: ?string, reps: ?string, done: bool}>, kg?: ?string, feeling: ?string, note: ?string}>  $log
     */
    public function __construct(
        public array $blocks,
        public array $log,
        public ?int $focus = null,
    ) {}

    /**
     * @param  iterable<WorkoutItem>  $items
     * @param  array<int|string, array{sets: list<array{kg: ?string, reps: ?string, done: bool}>, kg?: ?string, feeling: ?string, note: ?string}>  $log
     */
    public static function of(iterable $items, array $log, ?int $focus = null): self
    {
        return new self(Block::split($items), $log, $focus);
    }

    /**
     * @return list<array{kg: ?string, reps: ?string, done: bool}>
     */
    public function sets(WorkoutItem $item): array
    {
        return $this->log[$item->id]['sets'] ?? [];
    }

    /**
     * @return list<array{kg: ?string, reps: ?string, done: bool}>
     */
    public function series(WorkoutItem $item): array
    {
        return array_values(array_filter($this->sets($item), fn (array $set) => (bool) $set['done']));
    }

    public function top(WorkoutItem $item): ?float
    {
        $loads = array_filter(array_map(fn (array $set) => ParseLoad::kilograms($set['kg']), $this->series($item)), fn (?float $kg) => $kg !== null);

        return $loads === [] ? null : max($loads);
    }

    public function reps(WorkoutItem $item): ?string
    {
        $values = array_values(array_map(
            fn (array $set) => $item->measure === Measure::Time ? Measure::duration((int) $set['reps']) : (string) (int) $set['reps'],
            array_filter($this->series($item), fn (array $set) => is_numeric($set['reps'])),
        ));
        $distinct = array_values(array_unique($values));

        return match (true) {
            $distinct === [] => null,
            count($distinct) === 1 => $distinct[0],
            strlen(implode('-', $values)) <= 20 => implode('-', $values),
            default => $values[0].'–'.$values[count($values) - 1],
        };
    }

    /**
     * @return list<string>
     */
    public function lines(WorkoutItem $item): array
    {
        $timed = $item->measure === Measure::Time;

        return array_map(fn (array $set) => SessionSet::describe(
            ParseLoad::kilograms($set['kg']),
            ! $timed && is_numeric($set['reps']) ? (int) $set['reps'] : null,
            $timed && is_numeric($set['reps']) ? (int) $set['reps'] : null,
        ), $this->series($item));
    }

    public function summary(WorkoutItem $item): string
    {
        $count = count($this->series($item));
        $reps = $this->reps($item);
        $top = $this->top($item);

        return collect([
            $reps !== null ? $count.' × '.$reps : trans_choice(':count set|:count sets', $count),
            $top !== null ? SessionItemLog::formatKilograms($top).' kg' : null,
        ])->filter()->implode(' · ');
    }

    public function done(WorkoutItem $item): int
    {
        return count($this->series($item));
    }

    public function total(WorkoutItem $item): int
    {
        return count($this->sets($item));
    }

    public function finished(WorkoutItem $item): bool
    {
        return $this->done($item) >= $this->total($item);
    }

    public function closed(Block $block): bool
    {
        return collect($block->items)->every(fn (WorkoutItem $item) => $this->finished($item));
    }

    public function complete(): bool
    {
        return collect($this->blocks)->every(fn (Block $block) => $this->closed($block));
    }

    public function open(): ?Block
    {
        $focused = collect($this->blocks)->first(fn (Block $block) => collect($block->items)->contains('id', $this->focus));

        return $focused ?? collect($this->blocks)->first(fn (Block $block) => ! $this->closed($block));
    }

    public function following(): ?Block
    {
        $open = $this->open();
        $index = $open ? array_search($open, $this->blocks, true) : -1;
        $count = count($this->blocks);

        for ($step = 1; $step <= $count; $step++) {
            $block = $this->blocks[($index + $step) % $count];

            if ($block !== $open && ! $this->closed($block)) {
                return $block;
            }
        }

        return null;
    }

    public function next(?Block $block = null): ?WorkoutItem
    {
        $pending = collect(($block ?? $this->open())->items ?? [])->reject(fn (WorkoutItem $item) => $this->finished($item));

        return $pending->sortBy(fn (WorkoutItem $item) => $this->done($item))->first();
    }

    public function rest(): ?int
    {
        $block = $this->open();
        $item = $block ? $this->next($block) : null;

        if ($block === null || $item === null) {
            return null;
        }

        $after = new self($this->blocks, $this->tick(), $this->focus);

        if ($after->complete()) {
            return null;
        }

        $behind = collect($block->items)->contains(fn (WorkoutItem $other) => ! $after->finished($other) && $after->done($other) < $after->done($item));

        if ($behind) {
            return null;
        }

        return $block->items[count($block->items) - 1]->rest_seconds ?: null;
    }

    public function volume(): float
    {
        return collect($this->blocks)
            ->flatMap(fn (Block $block) => $block->items)
            ->reject(fn (WorkoutItem $item) => $item->measure === Measure::Time)
            ->sum(fn (WorkoutItem $item) => collect($this->series($item))->sum(fn (array $set) => (ParseLoad::kilograms($set['kg']) ?? 0) * (is_numeric($set['reps']) ? (int) $set['reps'] : 0)));
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function counts(): array
    {
        $items = collect($this->blocks)->flatMap(fn (Block $block) => $block->items);

        return [$items->sum(fn (WorkoutItem $item) => $this->done($item)), $items->sum(fn (WorkoutItem $item) => $this->total($item))];
    }

    /**
     * @return array<int|string, array{sets: list<array{kg: ?string, reps: ?string, done: bool}>, kg?: ?string, feeling: ?string, note: ?string}>
     */
    public function tick(): array
    {
        $item = $this->next();
        $log = $this->log;

        if ($item === null) {
            return $log;
        }

        $marked = false;
        $kg = null;
        $base = $log[$item->id]['kg'] ?? null;

        foreach ($log[$item->id]['sets'] as $index => $set) {
            if ($set['done']) {
                continue;
            }

            if (! $marked) {
                $log[$item->id]['sets'][$index]['done'] = $marked = true;
                $kg = $set['kg'];
            } elseif (blank($set['kg']) || $set['kg'] === $base) {
                $log[$item->id]['sets'][$index]['kg'] = $kg;
            }
        }

        $log[$item->id]['kg'] = $kg;

        return $log;
    }

    /**
     * @return array<int|string, array{sets: list<array{kg: ?string, reps: ?string, done: bool}>, kg?: ?string, feeling: ?string, note: ?string}>
     */
    public function untick(int $itemId, int $index): array
    {
        $log = $this->log;

        if (isset($log[$itemId]['sets'][$index])) {
            $log[$itemId]['sets'][$index]['done'] = false;
        }

        return $log;
    }
}
