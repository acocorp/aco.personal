@props([
    'href',
    'icon' => null,
    'current' => false,
    'badge' => null,
])

<a
    href="{{ $href }}"
    wire:navigate
    @if ($current) aria-current="page" @endif
    {{ $attributes->class([
        'flex h-9 shrink-0 items-center gap-2.5 rounded-full px-3.5 text-sm font-medium whitespace-nowrap transition-colors duration-150 ease-fluid focus-ring',
        'bg-ink text-surface' => $current,
        'text-ink-muted hover:bg-hover hover:text-ink' => ! $current,
    ]) }}
>
    @if ($icon)
        <flux:icon :icon="$icon" variant="outline" class="size-4.5 shrink-0" />
    @endif

    <span class="truncate">{{ $slot }}</span>

    @if ($badge)
        <span @class([
            'grid h-4.5 min-w-4.5 place-items-center rounded-full px-1 text-2xs font-semibold tabular-nums',
            'bg-warning text-surface' => ! $current,
            'bg-surface/20 text-surface' => $current,
            'ms-auto' => $icon,
        ]) data-test="nav-badge">{{ $badge }}</span>
    @endif
</a>
