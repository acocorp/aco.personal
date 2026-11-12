{{--
    A filter that turns on and off. As a button (aria-pressed, with wire:click), or
    as="checkbox" for a value of a list bound with wire:model, where several are usually on
    (layers of the agenda): on is a quiet raised chip, off fades. as="radio" for one choice
    among options that wrap (a starting profile), bound with wire:model and a shared name;
    the native radio keeps arrow keys and the group's ARIA. choice: a checkbox that is one of
    the options of a form field (a student's goals), styled like the radio chips, since off
    there means not picked, not hidden. size="lg": a taller chip that fills its cell, to tap on
    phones (the student's sign-up), the label allowed to wrap. count: a number after the label.
--}}
@props([
    'active' => false,
    'as' => 'button',
    'choice' => false,
    'count' => null,
    'size' => 'sm',
])

@php
    $classes = 'inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-md border font-medium select-none transition-colors duration-150 ease-fluid '
        .($size === 'lg' ? 'min-h-11 justify-center px-3 py-2 text-center text-sm leading-tight' : 'h-7 px-2.5 text-[13px] whitespace-nowrap');
    $off = 'border-line text-ink-muted hover:border-line-strong hover:text-ink';
    $on = 'border-transparent bg-ink text-canvas';
@endphp

@if ($as === 'checkbox' || $as === 'radio')
    <label {{ $attributes->only(['class', 'wire:key', 'data-test'])->class([
        $classes,
        'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus',
        'border-dashed border-line text-ink-subtle opacity-70 hover:opacity-100 has-checked:border-solid has-checked:border-line-strong has-checked:bg-surface has-checked:text-ink has-checked:opacity-100' => $as === 'checkbox' && ! $choice,
        $off.' has-checked:border-transparent has-checked:bg-ink has-checked:text-canvas has-checked:hover:border-transparent has-checked:hover:text-canvas' => $as === 'radio' || $choice,
    ]) }}>
        <input type="{{ $as }}" class="peer sr-only" {{ $attributes->except(['class', 'wire:key', 'data-test']) }} />
        {{ $slot }}
        @if ($count !== null)
            <span class="tabular-nums opacity-60">{{ $count }}</span>
        @endif
    </label>
@else
    <button type="button" aria-pressed="{{ $active ? 'true' : 'false' }}" {{ $attributes->class([$classes, 'focus-ring', $active ? $on : $off]) }}>
        {{ $slot }}
        @if ($count !== null)
            <span class="tabular-nums opacity-60">{{ $count }}</span>
        @endif
    </button>
@endif
