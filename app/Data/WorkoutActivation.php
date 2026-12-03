<?php

namespace App\Data;

readonly class WorkoutActivation
{
    /**
     * @param  array<string, RegionActivation>  $regions
     */
    public function __construct(public array $regions = []) {}

    public function isEmpty(): bool
    {
        return $this->regions === [];
    }

    /**
     * @return list<RegionActivation>
     */
    public function primary(): array
    {
        return array_values(array_filter($this->regions, fn (RegionActivation $region) => $region->primary !== []));
    }

    /**
     * @return list<RegionActivation>
     */
    public function focus(): array
    {
        $primary = $this->primary();
        $focus = array_slice($primary, 0, 2);

        if (isset($primary[2]) && count($primary[2]->primary) === count($primary[1]->primary)) {
            $focus[] = $primary[2];
        }

        return $focus;
    }

    /**
     * @return list<RegionActivation>
     */
    public function secondaryOnly(): array
    {
        return array_values(array_filter($this->regions, fn (RegionActivation $region) => $region->isSecondaryOnly()));
    }

    public function style(): string
    {
        return collect($this->regions)
            ->map(fn (RegionActivation $region) => "--m-{$region->region}:{$region->color()}")
            ->implode(';');
    }
}
