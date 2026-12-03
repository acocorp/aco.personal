<?php

namespace App\Services;

use App\Data\CatalogExercise;
use App\Enums\RestrictionTarget;
use App\Models\StudentRestriction;
use Illuminate\Support\Collection;

class RestrictionChecker
{
    /**
     * @param  iterable<StudentRestriction>  $restrictions
     * @return Collection<int, StudentRestriction>
     */
    public function conflicts(CatalogExercise $exercise, iterable $restrictions): Collection
    {
        $muscles = collect($exercise->muscles());
        $slugs = $muscles->pluck('slug');
        $groups = $muscles->pluck('group');

        return collect($restrictions)
            ->filter(fn (StudentRestriction $restriction) => match ($restriction->target_type) {
                RestrictionTarget::Muscle => $slugs->contains($restriction->target_slug),
                RestrictionTarget::MuscleGroup => $groups->contains($restriction->target_slug),
            })
            ->values();
    }

    public function hitsPrimary(CatalogExercise $exercise, StudentRestriction $restriction): bool
    {
        $primary = collect($exercise->primaryMuscles);

        return match ($restriction->target_type) {
            RestrictionTarget::Muscle => $primary->contains('slug', $restriction->target_slug),
            RestrictionTarget::MuscleGroup => $primary->contains('group', $restriction->target_slug),
        };
    }
}
