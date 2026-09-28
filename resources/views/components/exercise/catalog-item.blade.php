{{--
    One exercise of the library, as a row of the list or a card of the grid:
    select it (for adding several to a workout), favorite it, add it to a workout,
    and, in the menu, its aliases and (custom ones) edit and delete.
    The buttons call the exercises page (toggleFavorite, openAliases, edit, delete).
--}}
@props([
    'exercise',
    'grid' => false,
    'manages' => false,
    'favorite' => false,
    'selected' => false,
    // ['uses' => int, 'last' => CarbonImmutable] from SummarizeExerciseUsage, or null when never done.
    'usage' => null,
])

@php
    $catalog = app(App\Services\ExerciseCatalog::class);
    $key = $exercise->key();
    $aliases = $catalog->aliasesFor($key);
    $tags = array_filter([
        ...$exercise->equipment,
        App\Enums\ExerciseMechanic::tryFrom((string) $exercise->mechanic)?->label(),
        App\Enums\ExerciseLevel::tryFrom((string) $exercise->level)?->label(),
    ]);
    $checkboxId = 'pick-'.md5($key);
@endphp

<div
    {{ $attributes->class([
        'group/item relative transition-colors duration-150 ease-fluid',
        'flex flex-col overflow-hidden rounded-lg border bg-surface' => $grid,
        'flex items-center gap-3 px-3 py-2.5 sm:gap-4 sm:px-4' => ! $grid,
        'border-ink/40 bg-selected' => $grid && $selected,
        'border-line hover:border-line-strong' => $grid && ! $selected,
        'bg-selected' => ! $grid && $selected,
        'hover:bg-hover' => ! $grid && ! $selected,
    ]) }}
    data-test="exercise-row"
>
    <label for="{{ $checkboxId }}" @class(['flex shrink-0 cursor-pointer items-center', 'absolute inset-s-2 top-2 z-10 rounded bg-surface/90 p-1 ring-1 ring-line' => $grid])>
        <input
            id="{{ $checkboxId }}"
            type="checkbox"
            value="{{ $key }}"
            wire:model.live="selected"
            class="size-4 cursor-pointer rounded border-line-strong accent-ink"
            data-test="exercise-select"
        />
        <span class="sr-only">{{ __('Select :name', ['name' => $exercise->name]) }}</span>
    </label>

    <x-exercise.thumb :exercise="$exercise" :size="$grid ? 'fill' : 'row'" />

    <div @class(['min-w-0 flex-1', 'space-y-2 p-3' => $grid, 'space-y-1' => ! $grid])>
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="text-sm font-medium text-ink">{{ $exercise->name }}</span>
            @if ($exercise->isCustom())
                <x-kronofit.badge tone="info">{{ __('Custom') }}</x-kronofit.badge>
            @endif
            @if ($exercise->nameEn && $exercise->nameEn !== $exercise->name)
                <span class="text-xs text-ink-subtle">{{ $exercise->nameEn }}</span>
            @endif
        </div>

        <p class="text-[13px] text-ink-muted">
            {{ collect($exercise->primaryMuscles)->pluck('name')->implode(' · ') }}@if ($exercise->auxMuscles)<span class="text-ink-subtle"> · {{ collect($exercise->auxMuscles)->pluck('name')->implode(' · ') }}</span>@endif
        </p>

        @if ($tags || $aliases)
            <div class="flex flex-wrap items-center gap-1">
                @foreach ($tags as $tag)
                    <x-kronofit.badge>{{ $tag }}</x-kronofit.badge>
                @endforeach
                @if ($aliases)
                    <span class="ms-1 inline-flex min-w-0 items-center gap-1 text-xs text-ink-subtle">
                        <flux:icon.tag variant="micro" class="size-3" />
                        <span class="truncate">{{ implode(', ', $aliases) }}</span>
                    </span>
                @endif
            </div>
        @endif
    </div>

    <div @class([
        'flex shrink-0 items-center gap-3',
        'mt-auto justify-between border-t border-line px-3 py-2' => $grid,
    ])>
        <div @class(['min-w-24 text-xs text-ink-subtle', 'hidden lg:block' => ! $grid]) data-test="exercise-usage">
            @if ($usage)
                <div class="flex items-center gap-1 font-medium text-ink-muted">
                    <flux:icon.fire variant="micro" class="size-3.5 text-orange-500" />
                    {{ trans_choice(':count use|:count uses', $usage['uses']) }}
                </div>
                <div>{{ __('Last: :when', ['when' => match (true) {
                    $usage['last']->isToday() => __('today'),
                    $usage['last']->isYesterday() => __('yesterday'),
                    default => $usage['last']->diffForHumans(),
                }]) }}</div>
            @else
                {{ __('Not used yet') }}
            @endif
        </div>

        {{-- Without a picture the thumb already is the body map. --}}
        @if (! $grid && $catalog->thumbnailFor($exercise))
            <span class="hidden xl:block"><x-exercise.body-map :exercise="$exercise" class="h-11" /></span>
        @endif

        <div class="flex items-center gap-0.5">
            <flux:tooltip :content="$favorite ? __('Remove from favorites') : __('Add to favorites')" :class="$grid ? '' : 'max-sm:hidden'">
                <button
                    type="button"
                    wire:click="toggleFavorite('{{ $key }}')"
                    aria-pressed="{{ $favorite ? 'true' : 'false' }}"
                    aria-label="{{ __('Favorite :name', ['name' => $exercise->name]) }}"
                    class="grid size-8 place-items-center rounded-md text-ink-subtle transition-colors duration-150 ease-fluid hover:bg-hover hover:text-ink focus-ring aria-pressed:text-amber-500"
                    data-test="exercise-favorite"
                >
                    <flux:icon.star :variant="$favorite ? 'solid' : 'outline'" class="size-4.5" />
                </button>
            </flux:tooltip>

            <x-kronofit.icon-button
                icon="plus"
                :label="__('Add to a workout')"
                x-on:click="Livewire.dispatch('add-to-workout', { keys: [{{ Js::from($key) }}] })"
                data-test="exercise-add"
            />

            <flux:dropdown align="end">
                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('Options for :name', ['name' => $exercise->name])" />
                <flux:menu>
                    <flux:menu.item icon="eye" x-on:click="Livewire.dispatch('show-exercise', { key: {{ Js::from($key) }} })">{{ __('See details') }}</flux:menu.item>
                    @unless ($grid)
                        <flux:menu.item icon="star" wire:click="toggleFavorite('{{ $key }}')" class="sm:hidden">{{ $favorite ? __('Remove from favorites') : __('Add to favorites') }}</flux:menu.item>
                    @endunless
                    <flux:menu.item icon="tag" wire:click="openAliases('{{ $key }}')">{{ __('Aliases') }}</flux:menu.item>
                    @if ($exercise->isCustom() && $manages)
                        <flux:menu.separator />
                        <flux:menu.item icon="pencil" wire:click="edit({{ $exercise->ref }})">{{ __('Edit') }}</flux:menu.item>
                        <flux:menu.item
                            icon="trash"
                            variant="danger"
                            wire:click="delete({{ $exercise->ref }})"
                            wire:kf-confirm="{{ __('Delete :name?', ['name' => $exercise->name]) }}"
                            data-confirm-body="{{ __('Workouts that use it keep a copy.') }}"
                            data-confirm-label="{{ __('Delete') }}"
                        >{{ __('Delete') }}</flux:menu.item>
                    @endif
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>
</div>
