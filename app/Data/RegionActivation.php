<?php

namespace App\Data;

/**
 * How one area of the body map is worked in a workout: the exercises that train it
 * as a main muscle, and the ones that only reach it as an auxiliary one. A count of
 * exercises, not a measure of effort.
 */
readonly class RegionActivation
{
    /** Levels of the scale: 1, 2, and 3 for "3 or more". */
    public const MAX_LEVEL = 3;

    /**
     * @param  list<string>  $primary  names of the exercises with this area as a main muscle
     * @param  list<string>  $secondary  names of the exercises that reach it only as an auxiliary muscle
     */
    public function __construct(
        public string $region,
        public string $name,
        public array $primary,
        public array $secondary = [],
    ) {
        //
    }

    /**
     * 0 to 3: how many exercises train it as a main area, "3" meaning 3 or more.
     */
    public function level(): int
    {
        return min(self::MAX_LEVEL, count($this->primary));
    }

    public function isSecondaryOnly(): bool
    {
        return $this->primary === [] && $this->secondary !== [];
    }

    /**
     * The fill of the area: the main count sets the shade; auxiliary work alone gets
     * the faintest one, so it never reads as a main area.
     */
    public function color(): string
    {
        return $this->primary !== [] ? 'var(--am-'.$this->level().')' : 'var(--am-secondary)';
    }
}
