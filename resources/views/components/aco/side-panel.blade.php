{{--
    Context that sits beside the main content: filters, the student's details.
    docked: a sticky column from lg up and a drawer below it; otherwise always a drawer.
    Open the drawer from anywhere with $dispatch('aco-side-panel', name); Escape or the
    backdrop closes it. While it is a closed drawer, it is inert (out of the tab order).
--}}
@props([
    'name',
    'label',
    'docked' => true,
])

<div
    x-data="{
        open: false,
        drawer: {{ $docked ? "! window.matchMedia('(min-width: 64rem)').matches" : 'true' }},
    }"
    @if ($docked)
        x-init="window.matchMedia('(min-width: 64rem)').addEventListener('change', (event) => { drawer = ! event.matches; if (event.matches) open = false })"
    @endif
    x-on:aco-side-panel.window="if ($event.detail === @js($name)) open = true"
    x-on:keydown.escape.window="open = false"
    class="contents"
>
    <div
        x-show="open"
        x-cloak
        x-transition.opacity.duration.200ms
        x-on:click="open = false"
        @class(['fixed inset-0 z-40 bg-black/50', 'lg:hidden' => $docked])
        aria-hidden="true"
    ></div>

    <aside
        aria-label="{{ $label }}"
        x-bind:inert="drawer && ! open"
        x-bind:data-open="open ? '' : null"
        {{ $attributes->class($docked ? [
            'lg:sticky lg:top-6 lg:max-h-[calc(100dvh-3rem)] lg:overflow-y-auto',
            'max-lg:fixed max-lg:inset-y-0 max-lg:inset-e-0 max-lg:z-50 max-lg:w-[min(24rem,100vw)] max-lg:overflow-y-auto max-lg:bg-overlay max-lg:shadow-float',
            'max-lg:translate-x-full max-lg:transition-transform max-lg:duration-300 max-lg:ease-fluid max-lg:data-open:translate-x-0',
        ] : [
            'fixed inset-y-0 inset-e-0 z-50 w-[min(24rem,100vw)] overflow-y-auto bg-overlay shadow-float',
            'translate-x-full transition-transform duration-300 ease-fluid data-open:translate-x-0',
        ]) }}
    >
        <div @class(['sticky top-0 z-10 flex items-center justify-between gap-2 border-b border-line bg-overlay px-4 py-3', 'lg:hidden' => $docked])>
            <span class="text-sm font-semibold text-ink">{{ $label }}</span>
            <flux:button variant="ghost" size="sm" icon="x-mark" x-on:click="open = false" :aria-label="__('Close')" />
        </div>

        {{ $slot }}
    </aside>
</div>
