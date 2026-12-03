<?php

namespace App\Data;

readonly class RegionActivation
{
    public const MAX_LEVEL = 3;

    /**
     * @param  list<string>  $primary
     * @param  list<string>  $secondary
     */
    public function __construct(
        public string $region,
        public string $name,
        public array $primary,
        public array $secondary = [],
    ) {}

    public function level(): int
    {
        return min(self::MAX_LEVEL, count($this->primary));
    }

    public function isSecondaryOnly(): bool
    {
        return $this->primary === [] && $this->secondary !== [];
    }

    public function color(): string
    {
        return $this->primary !== [] ? 'var(--am-'.$this->level().')' : 'var(--am-secondary)';
    }
}
