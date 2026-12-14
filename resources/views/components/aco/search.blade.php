@props([
    'placeholder' => null,
    'shortcut' => false,
    'size' => null,
    'count' => 0,
    'clear' => null,
    'result' => null,
])

@php
    $placeholder ??= __('Search');
    $focus = $shortcut
        ? "if (! \$event.target.closest('input, textarea, select, [contenteditable]')) { \$event.preventDefault(); \$el.querySelector('input')?.focus() }"
        : null;
@endphp

@isset($filters)
    <div
        x-data="{ filled: false }"
        x-init="filled = $refs.query.value !== ''"
        @if ($focus) x-on:keydown.slash.window="{{ $focus }}" @endif
        {{ $attributes->only('class')->class('flex min-h-11 min-w-0 flex-wrap items-center gap-1.5 rounded-xl border border-line bg-surface py-1.5 ps-3 pe-1.5 shadow-raised transition-colors duration-150 ease-fluid focus-within:border-line-strong has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-1 has-[input:focus-visible]:outline-focus') }}
    >
        <flux:icon.magnifying-glass variant="mini" class="size-4 shrink-0 text-ink-subtle" />

        @isset($applied)
            {{ $applied }}
        @endisset

        <input
            type="search"
            x-ref="query"
            x-on:input="filled = $event.target.value !== ''"
            autocomplete="off"
            placeholder="{{ $placeholder }}"
            aria-label="{{ $placeholder }}"
            class="h-8 min-w-32 flex-1 bg-transparent text-sm text-ink outline-none placeholder:text-ink-subtle"
            {{ $attributes->except('class') }}
        />

        <button
            type="button"
            x-show="filled"
            x-cloak
            x-on:click="$refs.query.value = ''; $refs.query.dispatchEvent(new Event('input')); $refs.query.focus()"
            aria-label="{{ __('Clear') }}"
            class="grid size-7 shrink-0 place-items-center rounded-full text-ink-subtle transition-colors hover:bg-hover hover:text-ink focus-ring"
        >
            <flux:icon.x-mark variant="micro" class="size-3.5" />
        </button>

        @if ($shortcut)
            <kbd x-show="! filled" aria-hidden="true" class="hidden h-5 min-w-5 place-items-center rounded-md border border-line px-1.5 font-sans text-[11px] font-medium text-ink-subtle sm:grid">/</kbd>
        @endif

        <span aria-hidden="true" class="mx-0.5 h-5 w-px shrink-0 bg-line"></span>

        <flux:dropdown align="end">
            <flux:button size="sm" variant="ghost" icon="adjustments-horizontal" data-test="filters">
                <span class="max-sm:sr-only">{{ __('Filters') }}</span>
                @if ($count)
                    <x-aco.badge tone="solid" class="tabular-nums">{{ $count }}</x-aco.badge>
                @endif
            </flux:button>

            <div popover="manual" class="w-[min(19rem,calc(100vw-2rem))] rounded-xl border border-line bg-overlay p-1.5 text-ink shadow-float" data-test="filters-panel">
                <div class="divide-y divide-line">
                    {{ $filters }}
                </div>

                @if ($clear || $result)
                    <div class="flex items-center gap-2 border-t border-line px-1 pt-2 pb-0.5">
                        @if ($clear)
                            <flux:button size="xs" variant="ghost" wire:click="{{ $clear }}" data-test="filters-clear">{{ __('Clear') }}</flux:button>
                        @endif
                        @if ($result)
                            <flux:button size="xs" variant="primary" class="ms-auto" x-on:click="$el.closest('[popover]').hidePopover()" data-test="filters-done">{{ $result }}</flux:button>
                        @endif
                    </div>
                @endif
            </div>
        </flux:dropdown>
    </div>
@else
    <div
        @if ($focus)
            x-data
            x-on:keydown.slash.window="{{ $focus }}"
        @endif
        {{ $attributes->only('class')->class('min-w-0') }}
    >
        <flux:input
            type="search"
            icon="magnifying-glass"
            clearable
            :size="$size"
            :kbd="$shortcut ? '/' : null"
            :placeholder="$placeholder"
            autocomplete="off"
            {{ $attributes->except('class') }}
        />
    </div>
@endisset
