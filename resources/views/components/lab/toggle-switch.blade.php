{{-- Ported from xevrion/ui-lab (toggle-switch), MIT © 2026 Yash Bavadiya. Drag gesture not ported. --}}
@props(['label', 'description' => null])

@php($id = 'switch-'.Str::random(8))

<div
    x-data="labToggleSwitch()"
    x-modelable="checked"
    {{ $attributes->whereStartsWith('wire:model') }}
    {{ $attributes->whereDoesntStartWith('wire:model')->class('flex items-center justify-between gap-4 py-2') }}
>
    <label for="{{ $id }}" class="cursor-pointer select-none">
        <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $label }}</span>
        @if ($description)
            <span class="block text-sm text-zinc-500">{{ $description }}</span>
        @endif
    </label>

    {{-- The pseudo-element grows the hit area to 56x44. --}}
    <button
        id="{{ $id }}"
        type="button"
        role="switch"
        :aria-checked="checked"
        x-on:click="toggle()"
        x-on:pointerdown="pressed = true"
        x-on:pointerup="pressed = false"
        x-on:pointerleave="pressed = false"
        :class="checked ? 'bg-zinc-900 dark:bg-zinc-100' : 'bg-zinc-900/15 dark:bg-white/25'"
        class="relative h-7 w-12 shrink-0 cursor-pointer touch-manipulation rounded-full outline-hidden transition-colors duration-200 ease-lab select-none after:absolute after:-inset-x-1 after:-inset-y-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-solid focus-visible:outline-zinc-900 dark:focus-visible:outline-zinc-100"
    >
        <span
            aria-hidden="true"
            :style="`width: ${pressed ? 31 : 24}px; transform: translateX(${checked ? (pressed ? 13 : 20) : 0}px)`"
            :class="checked ? 'dark:bg-zinc-900' : ''"
            class="absolute top-0.5 left-0.5 h-6 rounded-full bg-white shadow-sm transition-[transform,width] duration-300 ease-[cubic-bezier(0.34,1.4,0.64,1)] motion-reduce:transition-none"
        ></span>
    </button>
</div>
