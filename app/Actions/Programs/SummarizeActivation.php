<?php

namespace App\Actions\Programs;

use App\Data\CatalogExercise;
use App\Data\RegionActivation;
use App\Data\WorkoutActivation;
use App\Services\BodyMap;

class SummarizeActivation
{
    /**
     * @param  iterable<CatalogExercise>  $exercises
     */
    public function handle(iterable $exercises): WorkoutActivation
    {
        $names = BodyMap::areas();
        $primary = [];
        $secondary = [];

        foreach ($exercises as $exercise) {
            $regions = BodyMap::regions($exercise->primaryMuscles, $exercise->auxMuscles);

            foreach ($regions['primary'] as $region) {
                $primary[$region][] = $exercise->name;
            }

            foreach ($regions['secondary'] as $region) {
                $secondary[$region][] = $exercise->name;
            }
        }

        $activations = collect(array_keys($primary + $secondary))
            ->filter(fn (string $region) => isset($names[$region]))
            ->map(fn (string $region) => new RegionActivation($region, $names[$region], $primary[$region] ?? [], $secondary[$region] ?? []))
            ->sort(fn (RegionActivation $a, RegionActivation $b) => [count($b->primary), count($b->secondary), $a->name] <=> [count($a->primary), count($a->secondary), $b->name])
            ->keyBy('region')
            ->all();

        return new WorkoutActivation($activations);
    }
}
