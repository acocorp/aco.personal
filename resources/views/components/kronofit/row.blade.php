{{--
    One line of a kronofit.rows list: leading visual, title and meta, trailing content.
    With href (a link) or action (a Livewire call), the whole row is clickable through
    the title, and buttons in the trailing slot still work on their own.
    dense: less padding, for rows inside panels and drawers.
--}}
@props([
    'href' => null,
    'action' => null,
    'navigate' => true,
    'current' => false,
    'dense' => false,
])

@php
    $interactive = $href !== null || $action !== null;
    // Stretches the title's link or button over the row; the trailing slot sits above it.
    $stretch = 'text-start after:absolute after:inset-0 focus-visible:outline-none';
@endphp

<li {{ $attributes->class([
    'group relative flex items-center gap-3',
    'px-3 py-2' => $dense,
    'px-4 py-2.5' => ! $dense,
    'transition-colors duration-150 ease-fluid hover:bg-hover has-[[data-row-target]:focus-visible]:bg-hover has-[[data-row-target]:focus-visible]:outline-2 has-[[data-row-target]:focus-visible]:-outline-offset-2 has-[[data-row-target]:focus-visible]:outline-focus' => $interactive,
    'bg-selected' => $current,
]) }}>
    @isset($leading)
        <div class="shrink-0">{{ $leading }}</div>
    @endisset

    <div class="min-w-0 flex-1">
        <div class="truncate text-sm font-medium text-ink">
            @if ($href !== null)
                <a href="{{ $href }}" @if ($navigate) wire:navigate @endif @if ($current) aria-current="page" @endif class="{{ $stretch }}" data-row-target>{{ $slot }}</a>
            @elseif ($action !== null)
                <button type="button" wire:click="{{ $action }}" class="{{ $stretch }}" data-row-target>{{ $slot }}</button>
            @else
                {{ $slot }}
            @endif
        </div>

        @isset($meta)
            <div class="mt-0.5 truncate text-xs text-ink-subtle">{{ $meta }}</div>
        @endisset
    </div>

    @isset($trailing)
        <div class="relative z-10 flex shrink-0 items-center gap-2">{{ $trailing }}</div>
    @endisset
</li>
