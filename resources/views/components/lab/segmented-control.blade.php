{{-- Ported from xevrion/ui-lab (segmented-control), MIT © 2026 Yash Bavadiya. --}}
@props([
    'label',
    'options' => [],
])

{{-- $options: [value => label]. Bind the selected value with wire:model; with no value yet, the first option takes the tab stop. --}}
<div
    x-data="labSegmentedControl()"
    x-modelable="value"
    {{ $attributes->whereStartsWith('wire:model') }}
    {{ $attributes->whereDoesntStartWith('wire:model')->class('max-w-full overflow-x-auto') }}
>
    <div
        x-ref="list"
        role="radiogroup"
        aria-label="{{ $label }}"
        x-on:keydown="onKeydown($event)"
        class="relative inline-flex rounded-full bg-zinc-100 p-1 shadow-raised has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-solid has-focus-visible:outline-zinc-900 dark:bg-zinc-900 dark:has-focus-visible:outline-zinc-100"
    >
        @foreach ($options as $value => $text)
            <button
                type="button"
                role="radio"
                data-value="{{ $value }}"
                :aria-checked="String(value) === '{{ $value }}'"
                :tabindex="String(value) === '{{ $value }}' || ({{ $loop->first ? 'true' : 'false' }} && (value === null || value === '')) ? 0 : -1"
                x-on:click="select('{{ $value }}')"
                class="flex h-8 items-center rounded-full px-4 text-sm font-medium whitespace-nowrap text-zinc-500 outline-hidden transition-[color] duration-150 ease-lab hover:text-zinc-900 dark:hover:text-zinc-100"
            >{{ $text }}</button>
        @endforeach

        {{-- wire:ignore.self: a Livewire morph would reset the style attribute and drop the clip insets. --}}
        <div
            x-ref="overlay"
            wire:ignore.self
            aria-hidden="true"
            :class="ready ? 'visible' : 'invisible'"
            style="clip-path: inset(var(--seg-t) var(--seg-r) var(--seg-b) var(--seg-l) round 9999px)"
            class="pointer-events-none absolute inset-0 flex rounded-full bg-zinc-900 p-1 text-white dark:bg-zinc-100 dark:text-zinc-900"
        >
            @foreach ($options as $text)
                <span class="flex h-8 items-center px-4 text-sm font-medium whitespace-nowrap">{{ $text }}</span>
            @endforeach
        </div>
    </div>
</div>
