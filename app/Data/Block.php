<?php

namespace App\Data;

use App\Models\WorkoutItem;

readonly class Block
{
    /**
     * @param  list<WorkoutItem>  $items
     */
    public function __construct(
        public int $number,
        public ?string $letter,
        public array $items,
    ) {}

    /**
     * @param  iterable<WorkoutItem>  $items
     * @return list<self>
     */
    public static function split(iterable $items): array
    {
        $groups = [];
        $current = [];

        foreach ($items as $item) {
            $current[] = $item;

            if (! $item->linked) {
                $groups[] = $current;
                $current = [];
            }
        }

        if ($current !== []) {
            $groups[] = $current;
        }

        $blocks = [];
        $letters = 0;

        foreach ($groups as $index => $group) {
            $blocks[] = new self($index + 1, count($group) > 1 ? chr(65 + $letters++) : null, $group);
        }

        return $blocks;
    }

    public function superset(): bool
    {
        return $this->letter !== null;
    }

    public function label(int $index): string
    {
        return $this->letter !== null ? $this->letter.($index + 1) : (string) $this->number;
    }

    public function place(int $index): ?string
    {
        return match (true) {
            ! $this->superset() => null,
            $index === 0 => 'first',
            $index === count($this->items) - 1 => 'last',
            default => 'middle',
        };
    }

    public function summary(): string
    {
        $size = count($this->items);

        return trans_choice(':count exercise|:count exercises', $size).' · '.__('rest after :label', ['label' => $this->label($size - 1)]);
    }
}
