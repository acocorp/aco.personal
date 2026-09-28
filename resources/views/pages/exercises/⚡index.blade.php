<?php

use App\Actions\Exercises\SummarizeExerciseUsage;
use App\Data\CatalogExercise;
use App\Enums\EquipmentFilter;
use App\Enums\ExerciseLevel;
use App\Enums\ExerciseMechanic;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\CustomExercise;
use App\Models\ExerciseFavorite;
use App\Models\ExerciseAlias;
use App\Services\BodyMap;
use App\Services\ExerciseCatalog;
use App\Services\KronoGymApi;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Exercises')] class extends Component {
    use InteractsWithTeamPersonals;

    /** Groups of the pills above the list, in the order personals think of them; others follow. */
    private const GROUP_ORDER = ['peitoral', 'costas', 'pernas', 'gluteos', 'ombros', 'bracos', 'core', 'panturrilha'];

    /** Chip filter name => property holding its values. */
    private const FILTERS = [
        'area' => 'selectedAreas',
        'equipment' => 'equipmentFilters',
        'mechanic' => 'mechanicFilters',
        'level' => 'levelFilters',
    ];

    #[Url(except: '')]
    public string $search = '';

    /** A muscle group from the gym API, picked in the pills. */
    #[Url(as: 'grupo', except: '')]
    public string $group = '';

    /**
     * Body map areas (BodyMap::areas()); an exercise that works any of them shows.
     *
     * @var list<string>
     */
    #[Url(as: 'areas', except: [])]
    public array $selectedAreas = [];

    /** @var list<string> EquipmentFilter values */
    #[Url(as: 'equipamento', except: [])]
    public array $equipmentFilters = [];

    /** @var list<string> ExerciseMechanic values */
    #[Url(as: 'mecanica', except: [])]
    public array $mechanicFilters = [];

    /** @var list<string> ExerciseLevel values */
    #[Url(as: 'nivel', except: [])]
    public array $levelFilters = [];

    /** Only the personal's favorites. */
    #[Url(as: 'favoritos', except: false)]
    public bool $onlyFavorites = false;

    /**
     * Exercise keys picked to add to a workout together.
     *
     * @var list<string>
     */
    public array $selected = [];

    /** relevance, used (most used first) or name. */
    #[Url(as: 'ordem', except: 'relevance')]
    public string $sort = 'relevance';

    /** list or grid, kept for the session. */
    #[Session]
    public string $display = 'list';

    public int $limit = ExerciseCatalog::DEFAULT_LIMIT;

    public ?int $editingId = null;

    public string $name = '';

    /** @var list<string> */
    public array $primaryMuscles = [];

    /** @var list<string> */
    public array $auxMuscles = [];

    public string $equipment = '';

    public ?string $aliasKey = null;

    public string $newAlias = '';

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
     * Open the drawer that adds the picked exercises to a student's workout.
     */
    public function addSelected(): void
    {
        $this->dispatch('add-to-workout', keys: array_values(array_filter($this->selected, is_string(...))));
    }

    #[On('exercises-added')]
    public function clearSelection(): void
    {
        $this->reset('selected');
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

        return app(KronoGymApi::class)->muscleGroups()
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
     * @template T of \BackedEnum
     *
     * @param  array<mixed>  $values
     * @param  class-string<T>  $enum
     * @return list<T>
     */
    private function cases(array $values, string $enum): array
    {
        return array_values(array_filter(array_map(fn (mixed $value) => is_string($value) ? $enum::tryFrom($value) : null, $values)));
    }

    /**
     * Muscles grouped by region, for the custom exercise form.
     *
     * @return Collection<string, Collection<int, array{slug: string, name: string, group: string}>>
     */
    #[Computed]
    public function musclesByGroup(): Collection
    {
        return app(KronoGymApi::class)->muscles()->groupBy('group')->sortKeys();
    }

    #[Computed]
    public function aliasExercise(): ?CatalogExercise
    {
        return $this->aliasKey ? app(ExerciseCatalog::class)->find($this->aliasKey) : null;
    }

    /**
     * @return Collection<int, ExerciseAlias>
     */
    #[Computed]
    public function aliases(): Collection
    {
        return $this->aliasKey
            ? ExerciseAlias::where('exercise_key', $this->aliasKey)->orderBy('alias')->get()
            : collect();
    }

    public function create(): void
    {
        Gate::authorize('create', CustomExercise::class);

        $this->reset('editingId', 'name', 'primaryMuscles', 'auxMuscles', 'equipment');
        $this->resetValidation();

        Flux::modal('exercise-form')->show();
    }

    public function edit(int $exerciseId): void
    {
        $exercise = CustomExercise::findOrFail($exerciseId);
        Gate::authorize('update', $exercise);

        $this->editingId = $exercise->id;
        $this->name = $exercise->name;
        $this->primaryMuscles = array_column($exercise->primary_muscles, 'slug');
        $this->auxMuscles = array_column($exercise->aux_muscles, 'slug');
        $this->equipment = (string) $exercise->equipment;
        $this->resetValidation();

        Flux::modal('exercise-form')->show();
    }

    public function save(): void
    {
        $exercise = $this->editingId ? CustomExercise::findOrFail($this->editingId) : null;
        $exercise ? Gate::authorize('update', $exercise) : Gate::authorize('create', CustomExercise::class);

        $muscles = app(KronoGymApi::class)->muscles()->keyBy('slug');

        $this->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('custom_exercises', 'name')->where('team_id', Auth::user()->current_team_id)->ignore($exercise?->id),
            ],
            'primaryMuscles' => ['required', 'array', 'min:1'],
            'primaryMuscles.*' => ['string', Rule::in($muscles->keys()->all())],
            'auxMuscles' => ['array'],
            'auxMuscles.*' => ['string', Rule::in($muscles->keys()->all())],
            'equipment' => ['nullable', 'string', 'max:80'],
        ]);

        $pick = fn (array $slugs) => array_values(array_map(fn (string $slug) => $muscles[$slug], $slugs));

        $attributes = [
            'name' => $this->name,
            'primary_muscles' => $pick($this->primaryMuscles),
            'aux_muscles' => $pick(array_values(array_diff($this->auxMuscles, $this->primaryMuscles))),
            'equipment' => blank($this->equipment) ? null : $this->equipment,
        ];

        $exercise ? $exercise->update($attributes) : CustomExercise::create($attributes);

        Flux::modal('exercise-form')->close();
        Flux::toast(variant: 'success', text: __('Exercise saved.'));

        unset($this->exercises);
    }

    public function delete(int $exerciseId): void
    {
        $exercise = CustomExercise::findOrFail($exerciseId);
        Gate::authorize('delete', $exercise);

        ExerciseAlias::where('exercise_key', $exercise->toCatalogExercise()->key())->delete();
        $exercise->delete();

        Flux::toast(variant: 'success', text: __('Exercise deleted. Workouts that use it keep a copy.'));

        unset($this->exercises);
    }

    public function openAliases(string $key): void
    {
        abort_if(app(ExerciseCatalog::class)->find($key) === null, 404);

        $this->aliasKey = $key;
        $this->reset('newAlias');
        $this->resetValidation();

        Flux::modal('exercise-aliases')->show();
    }

    public function addAlias(): void
    {
        abort_if($this->aliasExercise === null, 404);

        $this->validate(['newAlias' => ['required', 'string', 'max:80']]);

        ExerciseAlias::firstOrCreate([
            'exercise_key' => $this->aliasKey,
            'alias' => ExerciseCatalog::normalize($this->newAlias),
        ]);

        $this->reset('newAlias');
        app(ExerciseCatalog::class)->forgetAliases();
        unset($this->aliases, $this->exercises);
    }

    public function removeAlias(int $aliasId): void
    {
        ExerciseAlias::whereKey($aliasId)->delete();

        app(ExerciseCatalog::class)->forgetAliases();
        unset($this->aliases, $this->exercises);
    }
}; ?>

@php
    $areaNames = App\Services\BodyMap::areas();
    $picked = $this->pickedAreas();
    $chips = $this->chips();
    $total = $this->exercises->count();
    $favorites = $this->favorites;
    $selectedCount = count($selected);
    $loadingTargets = 'search,group,selectedAreas,equipmentFilters,mechanicFilters,levelFilters,onlyFavorites,sort,toggleArea,removeFilter,clearFilters';
@endphp

<x-kronofit.page
    :title="__('Exercises')"
    :description="__('Search the catalog the way you talk at the gym, or add your own exercises.')"
    x-data="{ panel: 'filters' }"
>
    <x-slot:actions>
        <flux:button variant="primary" icon="plus" size="sm" wire:click="create" data-test="new-exercise-button">{{ __('New exercise') }}</flux:button>
    </x-slot:actions>

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_19rem]">
        <div class="min-w-0 space-y-4">
            <div class="flex gap-2">
                <x-kronofit.search
                    wire:model.live.debounce.300ms="search"
                    shortcut
                    :placeholder="__('e.g., puxada, cadeira extensora, stiff')"
                    class="flex-1"
                    data-test="exercise-search"
                />

                <flux:button icon="adjustments-horizontal" class="lg:hidden" x-on:click="panel = 'filters'; $dispatch('kf-side-panel', 'exercise-filters')" data-test="open-filters">
                    <span class="max-sm:sr-only">{{ __('Filters') }}</span>
                    @if ($chips)
                        <x-kronofit.badge tone="solid">{{ count($chips) }}</x-kronofit.badge>
                    @endif
                </flux:button>
                <x-kronofit.icon-button icon="user" variant="outline" size="base" :label="__('Body map')" class="lg:hidden" x-on:click="panel = 'map'; $dispatch('kf-side-panel', 'exercise-filters')" data-test="open-body-map" />
            </div>

            <div class="-mx-4 flex gap-1.5 overflow-x-auto px-4 pb-0.5 scrollbar-none sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="{{ __('Muscle group') }}">
                <x-kronofit.filter-chip :active="$onlyFavorites" wire:click="$toggle('onlyFavorites')" :count="count($favorites) ?: null" data-test="only-favorites">
                    <flux:icon.star variant="micro" class="size-3.5" />
                    {{ __('Favorites') }}
                </x-kronofit.filter-chip>

                <span aria-hidden="true" class="mx-1 w-px shrink-0 self-stretch bg-line"></span>

                @foreach (['' => __('All')] + $this->groups->all() as $slug => $label)
                    <x-kronofit.filter-chip :active="$group === (string) $slug" wire:click="$set('group', '{{ $slug }}')" data-test="group-{{ $slug ?: 'all' }}">{{ $label }}</x-kronofit.filter-chip>
                @endforeach
            </div>

            @if ($chips)
                <div class="flex flex-wrap items-center gap-1.5" data-test="active-filters">
                    @foreach ($chips as [$filter, $value, $label])
                        <x-kronofit.chip :remove="'removeFilter(\''.$filter.'\', \''.$value.'\')'" :label="$label" wire:key="chip-{{ $filter }}-{{ $value }}">{{ $label }}</x-kronofit.chip>
                    @endforeach
                    <flux:button size="xs" variant="subtle" wire:click="clearFilters" data-test="clear-filters">{{ __('Clear filters') }}</flux:button>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3">
                <div class="flex items-center gap-3">
                    <span class="text-sm font-medium tabular-nums text-ink" data-test="exercises-count">{{ trans_choice(':count result|:count results', $total) }}</span>
                    <x-kronofit.loading :target="$loadingTargets" />
                </div>

                <div class="flex items-center gap-2">
                    <flux:select wire:model.live="sort" size="sm" class="w-44" :aria-label="__('Sort by')" data-test="exercise-sort">
                        <flux:select.option value="relevance">{{ __('Most relevant') }}</flux:select.option>
                        <flux:select.option value="used">{{ __('Most used') }}</flux:select.option>
                        <flux:select.option value="name">{{ __('Name (A–Z)') }}</flux:select.option>
                    </flux:select>

                    <x-kronofit.segmented wire:model.live="display" :label="__('Display')" :options="['list' => ['list-bullet', __('List')], 'grid' => ['squares-2x2', __('Grid')]]" />
                </div>
            </div>

            <div wire:loading.class="opacity-60" wire:target="{{ $loadingTargets }}" class="transition-opacity duration-150">
                @if ($total === 0)
                    <x-kronofit.empty-state
                        icon="magnifying-glass"
                        :title="$onlyFavorites && $favorites === [] ? __('No favorites yet.') : __('No exercise found. Try another name or create it.')"
                        :description="$onlyFavorites && $favorites === [] ? __('Star the exercises you use the most to keep them at hand.') : null"
                        data-test="exercises-empty"
                    >
                        <x-slot:actions>
                            @if ($chips || $group !== '' || $onlyFavorites)
                                <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                            @endif
                            <flux:button size="sm" icon="plus" wire:click="create">{{ __('New exercise') }}</flux:button>
                        </x-slot:actions>
                    </x-kronofit.empty-state>
                @elseif ($display === 'grid')
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($this->exercises->take($limit) as $exercise)
                            <x-exercise.catalog-item
                                wire:key="exercise-{{ $exercise->key() }}"
                                :exercise="$exercise"
                                grid
                                :manages="$this->managesTeam"
                                :favorite="isset($favorites[$exercise->key()])"
                                :selected="in_array($exercise->key(), $selected, true)"
                                :usage="$this->usage->get($exercise->key())"
                            />
                        @endforeach
                    </div>
                @else
                    <div class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface">
                        @foreach ($this->exercises->take($limit) as $exercise)
                            <x-exercise.catalog-item
                                wire:key="exercise-{{ $exercise->key() }}"
                                :exercise="$exercise"
                                :manages="$this->managesTeam"
                                :favorite="isset($favorites[$exercise->key()])"
                                :selected="in_array($exercise->key(), $selected, true)"
                                :usage="$this->usage->get($exercise->key())"
                            />
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($total > $limit)
                <div class="flex justify-center">
                    <flux:button size="sm" variant="ghost" wire:click="showMore" data-test="exercises-more">
                        {{ __('Show more') }} <span class="text-ink-subtle tabular-nums">({{ $total - $limit }})</span>
                    </flux:button>
                </div>
            @endif
        </div>

        <x-kronofit.side-panel name="exercise-filters" :label="__('Filters')" class="lg:rounded-lg lg:border lg:border-line lg:bg-surface" data-test="exercise-panel">
            <div class="flex flex-col gap-5 p-4">
                <x-kronofit.segmented x-model="panel" :label="__('Panel')" :options="['filters' => __('Filters'), 'map' => __('Body map')]" class="w-full *:flex-1" />

                <div x-show="panel === 'filters'" class="space-y-4">
                    <x-exercise.filter-section :title="__('Muscles')" :clear="$picked ? 'area' : null">
                        <button type="button" x-on:click="panel = 'map'" class="mx-auto flex rounded-md p-1 focus-ring" aria-label="{{ __('Pick on the body map') }}">
                            <x-exercise.body-map :regions="['primary' => $picked, 'secondary' => []]" class="h-28" />
                        </button>

                        <flux:checkbox.group wire:model.live="selectedAreas" class="grid grid-cols-2 items-start gap-x-3 gap-y-2" data-test="area-filters">
                            @foreach ($areaNames as $value => $label)
                                <flux:checkbox :value="$value" :label="$label" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-exercise.filter-section>

                    <x-exercise.filter-section :title="__('Equipment')" :clear="$equipmentFilters ? 'equipment' : null">
                        <flux:checkbox.group wire:model.live="equipmentFilters" class="grid grid-cols-2 items-start gap-x-3 gap-y-2" data-test="equipment-filters">
                            @foreach (App\Enums\EquipmentFilter::cases() as $case)
                                <flux:checkbox :value="$case->value" :label="$case->label()" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-exercise.filter-section>

                    <x-exercise.filter-section :title="__('Mechanic')" :clear="$mechanicFilters ? 'mechanic' : null" :note="__('Not every catalog exercise has this yet.')">
                        <flux:checkbox.group wire:model.live="mechanicFilters" class="grid grid-cols-2 items-start gap-x-3 gap-y-2" data-test="mechanic-filters">
                            @foreach (App\Enums\ExerciseMechanic::cases() as $case)
                                <flux:checkbox :value="$case->value" :label="$case->label()" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-exercise.filter-section>

                    <x-exercise.filter-section :title="__('Level')" :clear="$levelFilters ? 'level' : null" :note="__('Not every catalog exercise has this yet.')">
                        <flux:checkbox.group wire:model.live="levelFilters" class="grid grid-cols-2 items-start gap-x-3 gap-y-2" data-test="level-filters">
                            @foreach (App\Enums\ExerciseLevel::cases() as $case)
                                <flux:checkbox :value="$case->value" :label="$case->label()" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-exercise.filter-section>
                </div>

                <div x-show="panel === 'map'" x-cloak class="space-y-3">
                    <x-exercise.body-map-picker handler="toggleArea" :selected="$picked" class="mx-auto h-112" />

                    <div class="flex min-h-7 flex-wrap items-center justify-center gap-1.5 text-center text-xs text-ink-subtle">
                        @forelse ($picked as $value)
                            <x-kronofit.chip :remove="'toggleArea(\''.$value.'\')'" :label="$areaNames[$value]" wire:key="picked-{{ $value }}">{{ $areaNames[$value] }}</x-kronofit.chip>
                        @empty
                            {{ __('Tap one or more areas to see the exercises that work them.') }}
                        @endforelse

                        @if (count($picked) > 1)
                            <flux:button size="xs" variant="ghost" wire:click="clearFilters('area')">{{ __('Clear') }}</flux:button>
                        @endif
                    </div>
                </div>
            </div>
        </x-kronofit.side-panel>
    </div>

    @if ($selectedCount > 0)
        <div class="pointer-events-none fixed inset-x-0 bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-30 flex justify-center px-4 md:bottom-6 md:ps-17 lg:ps-60" data-test="selection-bar">
            <div class="pointer-events-auto flex items-center gap-2 rounded-lg border border-line-strong bg-overlay py-1.5 ps-3.5 pe-1.5 shadow-float">
                <span class="text-sm font-medium tabular-nums text-ink">{{ trans_choice(':count selected|:count selected', $selectedCount) }}</span>
                <flux:button size="sm" variant="ghost" wire:click="clearSelection">{{ __('Clear') }}</flux:button>
                <flux:button size="sm" variant="primary" icon="plus" wire:click="addSelected" data-test="add-selected">{{ __('Add to a workout') }}</flux:button>
            </div>
        </div>
    @endif

    <x-kronofit.drawer name="exercise-form" size="lg" :title="$editingId ? __('Edit exercise') : __('New exercise')" :description="__('Exercises your team does that the catalog lacks.')">
        <form wire:submit="save" id="exercise-form" class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" :label="__('Name')" required data-test="exercise-name" />
                <flux:input wire:model="equipment" :label="__('Equipment')" :placeholder="__('e.g., cable, machine, band')" />
            </div>

            @if ($this->musclesByGroup->isEmpty())
                <x-kronofit.alert tone="warning">{{ __('The muscle list is unavailable right now. Try again in a few minutes.') }}</x-kronofit.alert>
            @else
                <div class="grid gap-6 sm:grid-cols-2">
                    @foreach (['primaryMuscles' => [__('Main muscles'), __('Used to warn about restrictions.')], 'auxMuscles' => [__('Auxiliary muscles'), __('Stabilizers and helpers.')]] as $model => [$label, $description])
                        <flux:checkbox.group wire:model="{{ $model }}" :label="$label" :description="$description" class="grid gap-2">
                            @foreach ($this->musclesByGroup as $groupSlug => $muscles)
                                <div class="eyebrow pt-2">{{ App\Services\KronoGymApi::groupLabel($groupSlug) }}</div>
                                @foreach ($muscles as $muscle)
                                    <flux:checkbox :value="$muscle['slug']" :label="$muscle['name']" />
                                @endforeach
                            @endforeach
                        </flux:checkbox.group>
                    @endforeach
                </div>
            @endif
        </form>

        <x-slot:footer>
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button variant="primary" type="submit" form="exercise-form" data-test="exercise-save">{{ __('Save') }}</flux:button>
        </x-slot:footer>
    </x-kronofit.drawer>

    <x-kronofit.dialog
        name="exercise-aliases"
        :title="__('Aliases')"
        :description="__('The names your team uses for :name. They show up in searches.', ['name' => $this->aliasExercise?->name])"
    >
        <div class="space-y-4">
            <div class="flex flex-wrap gap-1.5">
                @forelse ($this->aliases as $alias)
                    <x-kronofit.chip :remove="'removeAlias('.$alias->id.')'" :label="$alias->alias" wire:key="alias-{{ $alias->id }}">{{ $alias->alias }}</x-kronofit.chip>
                @empty
                    <p class="text-sm text-ink-subtle">{{ __('No aliases yet.') }}</p>
                @endforelse
            </div>

            <form wire:submit="addAlias" class="flex gap-2">
                <flux:input wire:model="newAlias" :placeholder="__('e.g., puxada aberta')" maxlength="80" class="flex-1" data-test="alias-input" />
                <flux:button type="submit" icon="plus">{{ __('Add') }}</flux:button>
            </form>
            <flux:error name="newAlias" />
        </div>
    </x-kronofit.dialog>
</x-kronofit.page>
