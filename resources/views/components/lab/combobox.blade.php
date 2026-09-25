{{-- Ported from xevrion/ui-lab (combobox), MIT © 2026 Yash Bavadiya. --}}
@props([
    'label',
    'handler',
    'placeholder' => null,
])

{{--
    Bind the query with wire:model on the component (e.g. wire:model.live.debounce.250ms="query").
    Options slot: <li role="option" id="…" data-value="{key}" x-on:pointermove="onPointerMove($event, {index})"
    x-on:mousedown.prevent x-on:click="choose($el)" class="h-14 …">. The handler receives the data-value.
--}}
@php($id = 'combobox-'.Str::random(8))

<div
    x-data="labCombobox({ handler: @js($handler) })"
    x-on:click.outside="hide()"
    {{ $attributes->whereDoesntStartWith('wire:model')->class('relative w-full') }}
>
    <label for="{{ $id }}" class="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $label }}</label>

    <div class="relative flex h-11 items-center rounded-xl bg-white shadow-raised transition-[box-shadow] duration-150 ease-lab focus-within:shadow-[0_0_0_1.5px_var(--color-zinc-900)] dark:bg-zinc-950 dark:focus-within:shadow-[0_0_0_1.5px_var(--color-zinc-100)]">
        <span aria-hidden="true" class="pointer-events-none grid size-11 shrink-0 place-items-center text-zinc-500">
            <svg viewBox="0 0 16 16" class="size-4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="7" cy="7" r="4.5" /><path d="m10.5 10.5 3 3" /></svg>
        </span>
        <input
            id="{{ $id }}"
            type="text"
            role="combobox"
            autocomplete="off"
            aria-autocomplete="list"
            aria-controls="{{ $id }}-list"
            :aria-expanded="open"
            :aria-activedescendant="activeId"
            placeholder="{{ $placeholder }}"
            {{ $attributes->whereStartsWith('wire:model') }}
            x-on:focus="show()"
            x-on:input="show()"
            x-on:keydown="onKeydown($event)"
            class="h-full min-w-0 flex-1 bg-transparent pr-3 text-[15px] text-zinc-900 outline-hidden placeholder:text-zinc-500 dark:text-zinc-100"
            data-test="combobox-input"
        />
    </div>

    {{-- Always mounted so it can fade out. Grows from its top edge, the side touching the input. --}}
    <div
        :class="open ? 'visible scale-100 opacity-100 duration-150' : 'invisible scale-[0.97] opacity-0 duration-100 motion-reduce:scale-100'"
        class="absolute inset-x-0 top-full z-20 mt-2 origin-top rounded-xl bg-white p-1 shadow-raised transition-[opacity,scale,visibility] ease-lab motion-reduce:transition-[opacity,visibility] dark:bg-zinc-950"
    >
        <ul
            x-ref="listbox"
            id="{{ $id }}-list"
            role="listbox"
            aria-label="{{ $label }}"
            x-init="$wire.$hook('morphed', () => $nextTick(() => reset()))"
            class="relative max-h-[284px] overflow-y-auto overscroll-contain"
        >
            <li
                x-ref="pill"
                role="presentation"
                aria-hidden="true"
                :class="open && engaged ? 'opacity-100' : 'opacity-0'"
                class="pointer-events-none absolute inset-x-0 top-0 h-14 rounded-lg bg-zinc-900/[0.06] transition-[transform,opacity] duration-180 ease-lab dark:bg-white/[0.08]"
            ></li>
            {{ $slot }}
        </ul>
    </div>
</div>
