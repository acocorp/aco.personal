{{--
    A panel from the right edge for details, quick edits and longer forms, so the page
    behind keeps its place. A Flux flyout modal: open it with Flux::modal($name)->show()
    or flux:modal.trigger. Header with the title (or a heading slot) and a close button,
    the content scrolls, the footer slot stays at the bottom. size: sm, md or lg.
    position: right, or bottom for a sheet (the phone's "More" menu).
--}}
@props([
    'name',
    'title' => null,
    'description' => null,
    'size' => 'md',
    'position' => 'right',
])

@php
    $modalAttributes = $attributes->class($position === 'bottom' ? 'max-h-[85dvh] rounded-t-xl' : [
        'w-full',
        match ($size) {
            'sm' => 'md:w-96',
            'lg' => 'md:w-168',
            default => 'md:w-128',
        },
    ]);
@endphp

<flux:modal :name="$name" variant="flyout" :position="$position === 'bottom' ? 'bottom' : null" :closable="false" data-aco-drawer :attributes="$modalAttributes">
    <div @class(['flex flex-col', 'min-h-dvh' => $position !== 'bottom'])>
        <header class="sticky top-0 z-10 flex items-start gap-3 border-b border-line bg-overlay px-5 py-4">
            <div class="min-w-0 flex-1">
                @isset($heading)
                    {{ $heading }}
                @else
                    <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
                    @if ($description)
                        <p class="mt-0.5 text-sm text-ink-muted">{{ $description }}</p>
                    @endif
                @endisset
            </div>

            <flux:modal.close>
                <flux:button variant="ghost" size="sm" icon="x-mark" class="-me-1.5 -mt-0.5" :aria-label="__('Close')" />
            </flux:modal.close>
        </header>

        <div class="flex-1 px-5 py-5">
            {{ $slot }}
        </div>

        @isset($footer)
            <footer class="sticky bottom-0 z-10 flex flex-wrap items-center justify-end gap-2 border-t border-line bg-overlay px-5 py-3">
                {{ $footer }}
            </footer>
        @endisset
    </div>
</flux:modal>
