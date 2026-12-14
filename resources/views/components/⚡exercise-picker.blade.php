<?php

use App\Data\CatalogExercise;
use App\Livewire\Concerns\FiltersExerciseCatalog;
use App\Models\Client;
use App\Models\ClientRestriction;
use App\Services\ExerciseCatalog;
use App\Services\RestrictionChecker;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

new class extends Component {
    use FiltersExerciseCatalog;

    /** @var list<array{id: int, key: string, name: string, linked: bool, label: string, place: ?string, summary: string}> */
    #[Reactive]
    public array $lineup = [];

    #[Locked]
    public ?string $clientUlid = null;

    #[Locked]
    public string $workoutTitle = '';

    public string $search = '';

    public string $group = '';

    /** @var list<string> */
    public array $selectedAreas = [];

    /** @var list<string> */
    public array $equipmentFilters = [];

    /** @var list<string> */
    public array $mechanicFilters = [];

    /** @var list<string> */
    public array $levelFilters = [];

    public bool $onlyFavorites = false;

    public string $sort = 'relevance';

    public int $limit = ExerciseCatalog::DEFAULT_LIMIT;

    public bool $ready = false;

    #[On('open-exercise-picker')]
    public function open(): void
    {
        $this->ready = true;

        Flux::modal('exercise-picker')->show();
    }

    #[Computed]
    public function client(): ?Client
    {
        return $this->clientUlid
            ? Client::query()->visibleTo(Auth::user())->with('restrictions')->where('ulid', $this->clientUlid)->first()
            : null;
    }

    /**
     * @return Collection<int, ClientRestriction>
     */
    public function conflicts(CatalogExercise $exercise): Collection
    {
        return $this->client ? app(RestrictionChecker::class)->conflicts($exercise, $this->client->restrictions) : collect();
    }

    public function pick(string $key): void
    {
        abort_if(app(ExerciseCatalog::class)->find($key) === null, 404);

        $this->dispatch('exercise-picked', key: $key);
    }

    public function move(int $item, int $position): void
    {
        $this->dispatch('workout-item-moved', itemId: $item, position: $position);
    }

    public function drop(int $item): void
    {
        $this->dispatch('workout-item-removed', itemId: $item);
    }

    public function linkItem(int $item, bool $linked): void
    {
        $this->dispatch('workout-item-linked', itemId: $item, linked: $linked);
    }
}; ?>

@php
    $areaNames = App\Services\BodyMap::areas();
    $picked = $this->pickedAreas();
    $chips = $this->chips();
    $favorites = $ready ? $this->favorites : [];
    $results = $ready ? $this->exercises : collect();
    $total = $results->count();
    $catalog = app(App\Services\ExerciseCatalog::class);
    $inWorkout = collect($lineup)->countBy('key')->all();
    $lined = $lineup ? __('In the workout').' · '.count($lineup) : __('In the workout');
    $loadingTargets = 'search,group,selectedAreas,equipmentFilters,mechanicFilters,levelFilters,onlyFavorites,sort,toggleArea,removeFilter,clearFilters,showMore';
@endphp

<div>
    <x-aco.dialog
        name="exercise-picker"
        size="xl"
        :title="__('Add exercise')"
        :description="$workoutTitle ? __('To :name. Each exercise goes in at the end; the list stays open for the next one.', ['name' => $workoutTitle]) : null"
    >
        <div x-data="{ tab: 'results' }" class="space-y-4" data-test="exercise-picker">
            <x-aco.segmented x-model="tab" :label="__('Panel')" :options="['results' => __('Exercises'), 'filters' => $chips ? __('Filters').' · '.count($chips) : __('Filters'), 'lineup' => $lined]" class="w-full *:flex-1 lg:hidden" />

            <div class="grid items-start gap-6 lg:grid-cols-[14rem_minmax(0,1fr)_16rem] xl:grid-cols-[16rem_minmax(0,1fr)_18rem]">
                <div class="space-y-4 lg:sticky lg:top-0 lg:max-h-[70dvh] lg:overflow-y-auto lg:pe-2" :class="tab === 'filters' || 'max-lg:hidden'" data-test="picker-filters">
                    <x-exercise.filter-section :title="__('Favorites')">
                        <div class="flex items-center justify-between gap-3">
                            <flux:checkbox wire:model.live="onlyFavorites" :label="__('Only favorites')" data-test="picker-favorites" />
                            @if ($favorites)
                                <span class="text-sm tabular-nums text-ink-subtle">{{ count($favorites) }}</span>
                            @endif
                        </div>
                    </x-exercise.filter-section>

                    <x-exercise.filter-section :title="__('Muscles')" :clear="$picked ? 'area' : null">
                        <x-exercise.body-map-picker handler="toggleArea" :selected="$picked" class="mx-auto h-72" />

                        <flux:checkbox.group wire:model.live="selectedAreas" class="grid grid-cols-2 items-start gap-x-3 gap-y-2" data-test="picker-area-filters">
                            @foreach ($areaNames as $value => $label)
                                <flux:checkbox :value="$value" :label="$label" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-exercise.filter-section>

                    <x-exercise.filter-section :title="__('Equipment')" :clear="$equipmentFilters ? 'equipment' : null">
                        <flux:checkbox.group wire:model.live="equipmentFilters" class="grid grid-cols-2 items-start gap-x-3 gap-y-2" data-test="picker-equipment-filters">
                            @foreach (App\Enums\EquipmentFilter::cases() as $case)
                                <flux:checkbox :value="$case->value" :label="$case->label()" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-exercise.filter-section>

                    <x-exercise.filter-section :title="__('Mechanic')" :clear="$mechanicFilters ? 'mechanic' : null" :note="__('Not every catalog exercise has this yet.')">
                        <flux:checkbox.group wire:model.live="mechanicFilters" class="grid grid-cols-2 items-start gap-x-3 gap-y-2">
                            @foreach (App\Enums\ExerciseMechanic::cases() as $case)
                                <flux:checkbox :value="$case->value" :label="$case->label()" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-exercise.filter-section>

                    <x-exercise.filter-section :title="__('Level')" :clear="$levelFilters ? 'level' : null" :note="__('Not every catalog exercise has this yet.')">
                        <flux:checkbox.group wire:model.live="levelFilters" class="grid grid-cols-2 items-start gap-x-3 gap-y-2">
                            @foreach (App\Enums\ExerciseLevel::cases() as $case)
                                <flux:checkbox :value="$case->value" :label="$case->label()" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-exercise.filter-section>
                </div>

                <div class="min-w-0 space-y-3" :class="tab === 'results' || 'max-lg:hidden'">
                    <x-aco.search
                        wire:model.live.debounce.250ms="search"
                        :placeholder="__('e.g., puxada, cadeira extensora, stiff')"
                        autofocus
                        data-test="picker-search"
                    />

                    @if ($chips)
                        <div class="flex flex-wrap items-center gap-1.5 lg:hidden" data-test="picker-active-filters">
                            @foreach ($chips as [$filter, $value, $label])
                                <x-aco.chip :remove="'removeFilter(\''.$filter.'\', \''.$value.'\')'" :label="$label" wire:key="picker-chip-{{ $filter }}-{{ $value }}">{{ $label }}</x-aco.chip>
                            @endforeach
                            <flux:button size="xs" variant="subtle" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3">
                        <div class="flex items-center gap-3">
                            <span class="text-sm font-medium tabular-nums text-ink" data-test="picker-count">{{ trans_choice(':count result|:count results', $total) }}</span>
                            <x-aco.loading :target="$loadingTargets.',pick'" />
                        </div>

                        <flux:select wire:model.live="sort" size="sm" class="w-44" :aria-label="__('Sort by')">
                            <flux:select.option value="relevance">{{ __('Most relevant') }}</flux:select.option>
                            <flux:select.option value="used">{{ __('Most used') }}</flux:select.option>
                            <flux:select.option value="name">{{ __('Name (A–Z)') }}</flux:select.option>
                        </flux:select>
                    </div>

                    <div wire:loading.class="opacity-60" wire:target="{{ $loadingTargets }}" class="transition-opacity duration-150">
                        @if (! $ready)
                            <div class="flex justify-center py-10 text-ink-subtle"><flux:icon.loading variant="mini" /></div>
                        @elseif ($total === 0)
                            <x-aco.empty-state icon="magnifying-glass" :title="__('No exercise found. Try another name or create it in Exercises.')" data-test="picker-empty">
                                @if ($chips || $group !== '' || $onlyFavorites)
                                    <x-slot:actions>
                                        <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                                    </x-slot:actions>
                                @endif
                            </x-aco.empty-state>
                        @else
                            <ul class="divide-y divide-line overflow-hidden card" aria-label="{{ __('Exercises') }}">
                                @foreach ($results->take($limit) as $exercise)
                                    @php
                                        $key = $exercise->key();
                                        $conflicts = $this->conflicts($exercise);
                                        $avoid = $conflicts->contains('severity', App\Enums\RestrictionSeverity::Avoid);
                                        $times = $inWorkout[$key] ?? 0;
                                        $favorite = isset($favorites[$key]);
                                        $tags = array_filter([
                                            ...$exercise->equipment,
                                            App\Enums\ExerciseMechanic::tryFrom((string) $exercise->mechanic)?->label(),
                                            App\Enums\ExerciseLevel::tryFrom((string) $exercise->level)?->label(),
                                        ]);
                                    @endphp
                                    <li wire:key="pick-{{ $key }}" @class(['flex items-center gap-3 px-3 py-2.5 transition-colors duration-150 ease-fluid hover:bg-hover sm:gap-4', 'shadow-[inset_2px_0_0_var(--color-red-500)]' => $avoid]) data-test="picker-option">
                                        <x-exercise.thumb :exercise="$exercise" size="row" />

                                        <div class="min-w-0 flex-1 space-y-1">
                                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                <span class="text-sm font-medium text-ink">{{ $exercise->name }}</span>
                                                @if ($exercise->isCustom())
                                                    <x-aco.badge tone="info">{{ __('Custom') }}</x-aco.badge>
                                                @endif
                                                @if ($times)
                                                    <x-aco.badge tone="success" icon="check" data-test="picker-in-workout">{{ $times > 1 ? __('In the workout · :count×', ['count' => $times]) : __('In the workout') }}</x-aco.badge>
                                                @endif
                                            </div>
                                            <p class="text-[13px] text-ink-muted">
                                                {{ collect($exercise->primaryMuscles)->pluck('name')->implode(' · ') }}@if ($exercise->auxMuscles)<span class="text-ink-subtle"> · {{ collect($exercise->auxMuscles)->pluck('name')->implode(' · ') }}</span>@endif
                                            </p>
                                            @if ($tags || $conflicts->isNotEmpty())
                                                <div class="flex flex-wrap items-center gap-1">
                                                    @foreach ($conflicts as $conflict)
                                                        <x-aco.badge :tone="$conflict->severity === App\Enums\RestrictionSeverity::Avoid ? 'danger' : 'warning'" icon="exclamation-triangle" data-test="picker-conflict">{{ $conflict->severity->label() }}: {{ $conflict->target_name }}</x-aco.badge>
                                                    @endforeach
                                                    @foreach ($tags as $tag)
                                                        <x-aco.badge>{{ $tag }}</x-aco.badge>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>

                                        @if ($catalog->thumbnailFor($exercise))
                                            <span class="hidden xl:block" aria-hidden="true"><x-exercise.body-map :exercise="$exercise" class="h-12" /></span>
                                        @endif

                                        <div class="flex shrink-0 items-center gap-0.5">
                                            <button
                                                type="button"
                                                wire:click="toggleFavorite('{{ $key }}')"
                                                aria-pressed="{{ $favorite ? 'true' : 'false' }}"
                                                aria-label="{{ __('Favorite :name', ['name' => $exercise->name]) }}"
                                                class="grid size-8 place-items-center rounded-md text-ink-subtle transition-colors duration-150 ease-fluid hover:bg-hover hover:text-ink focus-ring aria-pressed:text-amber-500 max-sm:hidden"
                                            >
                                                <flux:icon.star :variant="$favorite ? 'solid' : 'outline'" class="size-4.5" />
                                            </button>
                                            <flux:button size="sm" :variant="$times ? 'filled' : 'primary'" icon="plus" wire:click="pick('{{ $key }}')" :aria-label="__('Add :name', ['name' => $exercise->name])" data-test="picker-add">
                                                <span class="max-sm:sr-only">{{ __('Add') }}</span>
                                            </flux:button>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>

                            @if ($total > $limit)
                                <div class="flex justify-center pt-3">
                                    <flux:button size="sm" variant="ghost" wire:click="showMore" data-test="picker-more">
                                        {{ __('Show more') }} <span class="text-ink-subtle tabular-nums">({{ $total - $limit }})</span>
                                    </flux:button>
                                </div>
                            @endif
                        @endif
                    </div>
                </div>

                <div class="space-y-3 lg:sticky lg:top-0 lg:max-h-[70dvh] lg:overflow-y-auto" :class="tab === 'lineup' || 'max-lg:hidden'" data-test="picker-lineup">
                    <h3 class="headline text-[1.1875rem] leading-6 text-ink max-lg:sr-only">
                        {{ __('In the workout') }}@if ($lineup)<span class="ms-1.5 font-semibold tabular-nums text-ink-subtle">{{ count($lineup) }}</span>@endif
                    </h3>

                    @if ($lineup)
                        <x-aco.reorder-list handler="move" :label="__('Exercises of :name', ['name' => $workoutTitle])">
                            @foreach ($lineup as $entry)
                                <x-workout.step
                                    :place="$entry['place']"
                                    :summary="$entry['summary']"
                                    row="items-center gap-2 py-2 ps-1.5 pe-1"
                                    wire:key="lineup-{{ $entry['id'] }}"
                                    wire:sort:item="{{ $entry['id'] }}"
                                    data-reorder-id="{{ $entry['id'] }}"
                                    data-reorder-label="{{ $entry['name'] }}"
                                    ::class="grabbed === '{{ $entry['id'] }}' && 'z-20 scale-[1.01] shadow-float'"
                                    class="group/item transition-[scale,box-shadow] duration-200 ease-fluid"
                                    data-test="picker-lineup-item"
                                >
                                    @if ($loop->last)
                                        <span x-init="$el.closest('li').scrollIntoView({ block: 'nearest' })" class="hidden"></span>
                                    @endif
                                    <x-aco.reorder-handle :label="$entry['name']" />
                                    <span @class(['w-5 shrink-0 text-center text-2xs tabular-nums', 'font-bold text-ink' => $entry['place'], 'font-medium text-ink-subtle' => ! $entry['place']])>{{ $entry['label'] }}</span>
                                    <x-exercise.thumb :exercise="$catalog->find($entry['key'])" size="sm" :interactive="false" />
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium text-ink">{{ $entry['name'] }}</span>
                                    <x-aco.icon-button icon="x-mark" :label="__('Remove :name', ['name' => $entry['name']])" wire:click="drop({{ $entry['id'] }})" class="shrink-0" />

                                    <x-slot:after>
                                        @unless ($loop->last)
                                            <x-workout.link :item="$entry['id']" :name="$entry['name']" :linked="$entry['linked']" offset="start-4 sm:start-4.5" />
                                        @endunless
                                    </x-slot:after>
                                </x-workout.step>
                            @endforeach
                        </x-aco.reorder-list>
                    @else
                        <p class="text-sm text-ink-muted">{{ __('What you add shows up here, in order. Drag to change it.') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </x-aco.dialog>
</div>
