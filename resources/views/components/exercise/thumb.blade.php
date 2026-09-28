{{--
    Reference picture of an exercise; without one, the body map stands in.
    Interactive thumbs open the exercise preview (livewire:exercise-preview).
--}}
@props(['exercise' => null, 'size' => 'md', 'interactive' => true])

@php
    $src = $exercise ? app(App\Services\ExerciseCatalog::class)->thumbnailFor($exercise) : null;
    $classes = [
        match ($size) { 'sm' => 'size-9', 'lg' => 'size-16', default => 'size-12' },
        'relative grid shrink-0 place-items-center overflow-hidden rounded-lg ring-1 ring-zinc-200 dark:ring-zinc-700',
        // Pictures have a white background, so they keep it in dark mode too.
        'bg-white' => $src,
        'bg-zinc-50 dark:bg-white/5' => ! $src,
    ];
@endphp

@if ($interactive && $exercise)
    <button
        type="button"
        x-on:click="Livewire.dispatch('show-exercise', { key: @js($exercise->key()) })"
        aria-label="{{ __('See :name', ['name' => $exercise->name]) }}"
        {{ $attributes->class([...$classes, 'cursor-zoom-in transition hover:ring-zinc-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900 dark:hover:ring-zinc-500 dark:focus-visible:outline-zinc-100']) }}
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
