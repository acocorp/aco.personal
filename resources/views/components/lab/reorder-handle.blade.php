{{-- Ported from xevrion/ui-lab (reorder-list), MIT © 2026 Yash Bavadiya. --}}
@props(['label'])

<button
    type="button"
    wire:sort:handle
    aria-label="{{ __('Reorder :name', ['name' => $label]) }}"
    x-on:keydown="onHandleKeydown($event)"
    x-on:blur="onHandleBlur($event)"
    {{ $attributes->class('flex size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-lg text-zinc-400 outline-offset-2 transition-colors duration-150 ease-lab hover:bg-zinc-900/[0.06] hover:text-zinc-700 focus-visible:outline-2 focus-visible:outline-zinc-900 active:cursor-grabbing dark:hover:bg-white/[0.08] dark:hover:text-zinc-200 dark:focus-visible:outline-zinc-100') }}
>
    <svg viewBox="0 0 16 16" aria-hidden="true" class="size-4" fill="currentColor">
        <circle cx="6" cy="4" r="1.1" /><circle cx="10" cy="4" r="1.1" />
        <circle cx="6" cy="8" r="1.1" /><circle cx="10" cy="8" r="1.1" />
        <circle cx="6" cy="12" r="1.1" /><circle cx="10" cy="12" r="1.1" />
    </svg>
</button>
