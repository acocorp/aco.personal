<?php

namespace App\Livewire\Concerns;

use App\Actions\Exercises\SummarizeExerciseUsage;
use App\Data\CatalogExercise;
use App\Enums\EquipmentFilter;
use App\Enums\ExerciseLevel;
use App\Enums\ExerciseMechanic;
use App\Models\ExerciseFavorite;
use App\Services\BodyMap;
use App\Services\ExerciseCatalog;
use App\Services\KronofitGymApi;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

/**
 * Searching and filtering the exercise catalog: the jargon search, muscle group
 * pills, favorites, body map areas, equipment, mechanic and level, and the sort.
 * Shared by the Exercises page and the exercise picker of the workout builders,
 * so both find the same exercises the same way.
 *
 * The component declares the state (the Exercises page binds it to the URL):
 * string $search, string $group, list<string> $selectedAreas, $equipmentFilters,
 * $mechanicFilters, $levelFilters, bool $onlyFavorites, string $sort ('relevance',
 * 'used' or 'name') and int $limit.
 */
trait FiltersExerciseCatalog
{
    /** Groups of the pills above the list, in the order personals think of them; others follow. */
    private const GROUP_ORDER = ['peitoral', 'costas', 'pernas', 'gluteos', 'ombros', 'bracos', 'core', 'panturrilha'];

    /** Chip filter name => property holding its values. */
    private const FILTERS = [
        'area' => 'selectedAreas',
        'equipment' => 'equipmentFilters',
        'mechanic' => 'mechanicFilters',
        'level' => 'levelFilters',
    ];

    /**
     * The catalog with the team's custom exercises, filtered and sorted; the page
     * shows the first $limit. Filter values can come from the URL, so unknown ones are dropped.
     *
     * @return Collection<int, CatalogExercise>
     */
    #[Computed]
    public function exercises(): Collection
    {
        $uses = $this->usage->map(fn (array $usage) => $usage['uses'])->all();

        $results = app(ExerciseCatalog::class)->search(
            $this->search,
            muscleGroup: $this->groups->has($this->group) ? $this->group : null,
            limit: PHP_INT_MAX,
            equipment: $this->cases($this->equipmentFilters, EquipmentFilter::class),
            areas: $this->pickedAreas(),
            mechanics: $this->cases($this->mechanicFilters, ExerciseMechanic::class),
            levels: $this->cases($this->levelFilters, ExerciseLevel::class),
            popularity: $uses,
        );

        if ($this->onlyFavorites) {
            $results = $results->filter(fn (CatalogExercise $exercise) => isset($this->favorites[$exercise->key()]))->values();
        }

        return match ($this->sort) {
            'used' => $results->sortByDesc(fn (CatalogExercise $exercise) => $uses[$exercise->key()] ?? 0)->values(),
            'name' => $results->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            default => $results,
        };
    }

    /**
     * The personal's favorite exercises, as a set of keys.
     *
     * @return array<string, true>
     */
    #[Computed]
    public function favorites(): array
    {
        return ExerciseFavorite::keysForCurrentUser();
    }

    public function toggleFavorite(string $key): void
    {
        abort_if(app(ExerciseCatalog::class)->find($key) === null, 404);

        ExerciseFavorite::toggleForCurrentUser($key);

        $this->refreshFavorites();
    }

    #[On('favorites-changed')]
    public function refreshFavorites(): void
    {
        unset($this->favorites, $this->exercises);
    }

    /**
     * @return Collection<string, array{uses: int, last: CarbonImmutable}>
     */
    #[Computed]
    public function usage(): Collection
    {
        return app(SummarizeExerciseUsage::class)->handle();
    }

    /**
     * Muscle groups for the pills, keyed by slug.
     *
     * @return Collection<string, string>
     */
    #[Computed]
    public function groups(): Collection
    {
        $rank = array_flip(self::GROUP_ORDER);

        return app(KronofitGymApi::class)->muscleGroups()
            ->sortBy(fn (string $label, string $slug) => sprintf('%02d %s', $rank[$slug] ?? 99, $label));
    }

    /**
     * The selected areas that exist on the body map: the list can come from the URL.
     *
     * @return list<string>
     */
    public function pickedAreas(): array
    {
        return array_values(array_intersect(array_filter($this->selectedAreas, is_string(...)), array_keys(BodyMap::areas())));
    }

    /**
     * The active filters as chips: [filter, value, label]. The group has its own pills.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function chips(): array
    {
        $areas = BodyMap::areas();

        return [
            ...array_map(fn (string $area) => ['area', $area, $areas[$area]], $this->pickedAreas()),
            ...array_map(fn (EquipmentFilter $case) => ['equipment', $case->value, $case->label()], $this->cases($this->equipmentFilters, EquipmentFilter::class)),
            ...array_map(fn (ExerciseMechanic $case) => ['mechanic', $case->value, $case->label()], $this->cases($this->mechanicFilters, ExerciseMechanic::class)),
            ...array_map(fn (ExerciseLevel $case) => ['level', $case->value, $case->label()], $this->cases($this->levelFilters, ExerciseLevel::class)),
        ];
    }

    public function updated(string $property): void
    {
        if (in_array(Str::before($property, '.'), [...self::FILTERS, 'search', 'group', 'sort', 'onlyFavorites'], true)) {
            $this->limit = ExerciseCatalog::DEFAULT_LIMIT;
        }
    }

    /**
     * From the body map: add an area to the selection, or take it out when it is already there.
     */
    public function toggleArea(string $area): void
    {
        if (! array_key_exists($area, BodyMap::areas())) {
            return;
        }

        $picked = $this->pickedAreas();
        $this->selectedAreas = in_array($area, $picked, true) ? array_values(array_diff($picked, [$area])) : [...$picked, $area];
        $this->updated('selectedAreas');
    }

    public function removeFilter(string $filter, string $value): void
    {
        if ($property = self::FILTERS[$filter] ?? null) {
            $this->{$property} = array_values(array_diff(array_filter($this->{$property}, is_string(...)), [$value]));
            $this->updated($property);
        }
    }

    /**
     * Clear one filter, or all of them and the group. The search stays.
     */
    public function clearFilters(?string $filter = null): void
    {
        // Never an empty list: reset() with no names resets every property.
        $properties = $filter === null ? [...array_values(self::FILTERS), 'group', 'onlyFavorites'] : array_filter([self::FILTERS[$filter] ?? null]);

        if ($properties !== []) {
            $this->reset($properties);
            $this->updated('selectedAreas');
        }
    }

    public function showMore(): void
    {
        $this->limit += ExerciseCatalog::DEFAULT_LIMIT;
    }

    /**
     * The known cases among values that can come from the URL.
     *
     * @template T of BackedEnum
     *
     * @param  array<mixed>  $values
     * @param  class-string<T>  $enum
     * @return list<T>
     */
    private function cases(array $values, string $enum): array
    {
        return array_values(array_filter(array_map(fn (mixed $value) => is_string($value) ? $enum::tryFrom($value) : null, $values)));
    }
}
