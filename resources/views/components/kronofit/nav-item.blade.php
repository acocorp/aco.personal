{{--
    One destination of the main navigation. The current one is marked with a bar and
    aria-current. On tablets (md to lg) the sidebar is a rail: only the icon shows,
    the label stays for screen readers and as the tooltip. badge: a count that needs attention.
--}}
@props([
    'href',
    'icon',
    'current' => false,
    'badge' => null,
])

<a
    href="{{ $href }}"
    wire:navigate
    @if ($current) aria-current="page" @endif
    title="{{ trim($slot) }}"
    {{ $attributes->class([
        'group relative flex h-8 items-center gap-2.5 rounded-md px-2 text-sm font-medium transition-colors duration-150 ease-fluid focus-ring',
        'md:max-lg:h-10 md:max-lg:justify-center md:max-lg:px-0',
        'bg-selected text-ink' => $current,
        'text-ink-muted hover:bg-hover hover:text-ink' => ! $current,
    ]) }}
>
    @if ($current)
        <span aria-hidden="true" class="absolute inset-y-1.5 -inset-s-3 w-0.5 rounded-full bg-ink md:max-lg:-inset-s-2.5"></span>
    @endif

    <flux:icon :icon="$icon" variant="outline" :class="'size-4.5 shrink-0 '.($current ? 'text-ink' : 'text-ink-subtle group-hover:text-ink')" />

    <span class="truncate md:max-lg:sr-only">{{ $slot }}</span>

    @if ($badge)
        <span class="ms-auto rounded bg-amber-500/15 px-1.5 text-2xs leading-4 font-semibold tabular-nums text-warning md:max-lg:hidden" data-test="nav-badge">{{ $badge }}</span>
        <span aria-hidden="true" class="absolute top-1.5 inset-e-2 hidden size-2 rounded-full bg-amber-500 ring-2 ring-canvas md:max-lg:block"></span>
    @endif
</a>
