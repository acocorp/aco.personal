@props(['exercise' => null, 'size' => 'md', 'interactive' => true])

@php
    $src = $exercise ? app(App\Services\ExerciseCatalog::class)->thumbnailFor($exercise) : null;
    $classes = [
        match ($size) {
            'xs' => 'size-6 rounded ring-1 ring-line',
            'sm' => 'size-9 rounded-md ring-1 ring-line',
            'lg' => 'size-16 rounded-md ring-1 ring-line',
            'wide' => 'h-14 w-20 rounded-md ring-1 ring-line',
            'row' => 'size-12 rounded-md ring-1 ring-line sm:h-14 sm:w-20',
            'fill' => 'aspect-[4/3] w-full border-b border-line',
            'square' => 'aspect-square w-full rounded-md ring-1 ring-line',
            default => 'size-12 rounded-md ring-1 ring-line',
        },
        'relative grid shrink-0 place-items-center overflow-hidden',
        'bg-white' => $src,
        'bg-surface-2' => ! $src,
    ];
@endphp

@if ($interactive && $exercise)
    <button
        type="button"
        x-on:click="Livewire.dispatch('show-exercise', { key: @js($exercise->key()) })"
        aria-label="{{ __('See :name', ['name' => $exercise->name]) }}"
        {{ $attributes->class([...$classes, 'cursor-zoom-in transition-shadow duration-150 ease-fluid hover:ring-line-strong focus-ring']) }}
        data-test="exercise-thumb"
    >
        @if ($src)
            <img src="{{ $src }}" alt="" loading="lazy" decoding="async" class="size-full object-cover" />
        @else
            <x-exercise.body-map :exercise="$exercise" class="h-[80%]" />
        @endif
    </button>
@else
    <span {{ $attributes->class($classes) }} data-test="exercise-thumb">
        @if ($src)
            <img src="{{ $src }}" alt="" loading="lazy" decoding="async" class="size-full object-cover" />
        @else
            <x-exercise.body-map :exercise="$exercise" class="h-[80%]" />
        @endif
    </span>
@endif
