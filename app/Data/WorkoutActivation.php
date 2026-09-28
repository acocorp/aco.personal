<?php

namespace App\Data;

/**
 * The body map areas a workout works, from its exercises' muscles.
 */
readonly class WorkoutActivation
{
    /**
     * @param  array<string, RegionActivation>  $regions  by region, most worked first
     */
    public function __construct(public array $regions = [])
    {
        //
    }

    public function isEmpty(): bool
    {
        return $this->regions === [];
    }

    /**
     * Areas trained as a main muscle by at least one exercise.
     *
     * @return list<RegionActivation>
     */
    public function primary(): array
    {
        return array_values(array_filter($this->regions, fn (RegionActivation $region) => $region->primary !== []));
    }

    /**
     * The workout's focus: the two areas most exercises train as a main muscle,
     * and a third when it ties with the second, so a tie is not decided by name.
     *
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
     * Areas reached only as an auxiliary muscle.
     *
     * @return list<RegionActivation>
     */
    public function secondaryOnly(): array
    {
        return array_values(array_filter($this->regions, fn (RegionActivation $region) => $region->isSecondaryOnly()));
    }

    /**
     * Inline custom properties that fill the areas; the drawing reads --m-{area}.
     */
    public function style(): string
    {
        return collect($this->regions)
            ->map(fn (RegionActivation $region) => "--m-{$region->region}:{$region->color()}")
            ->implode(';');
    }
}
