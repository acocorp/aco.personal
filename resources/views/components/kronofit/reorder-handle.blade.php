{{-- Ported from xevrion/ui-lab (reorder-list), MIT © 2026 Yash Bavadiya. --}}
@props(['label'])

<button
    type="button"
    wire:sort:handle
    aria-label="{{ __('Reorder :name', ['name' => $label]) }}"
    x-on:keydown="onHandleKeydown($event)"
    x-on:blur="onHandleBlur($event)"
    {{ $attributes->class('flex size-7 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-ink-subtle transition-colors duration-150 ease-fluid hover:bg-hover hover:text-ink focus-ring active:cursor-grabbing') }}
>
    <svg viewBox="0 0 16 16" aria-hidden="true" class="size-4" fill="currentColor">
        <circle cx="6" cy="4" r="1.1" /><circle cx="10" cy="4" r="1.1" />
        <circle cx="6" cy="8" r="1.1" /><circle cx="10" cy="8" r="1.1" />
        <circle cx="6" cy="12" r="1.1" /><circle cx="10" cy="12" r="1.1" />
    </svg>
</button>
