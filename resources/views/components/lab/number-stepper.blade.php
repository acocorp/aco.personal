{{-- Ported from xevrion/ui-lab (number-stepper), MIT © 2026 Yash Bavadiya. Compact below sm so two fit side by side on phones. --}}
@props([
    'label',
    'min' => 0,
    'max' => 99,
    'step' => 1,
    'suffix' => null,
])

@php($id = 'stepper-'.Str::random(8))

<div
    x-data="labNumberStepper({ min: {{ (int) $min }}, max: {{ (int) $max }}, step: {{ (int) $step }} })"
    x-modelable="value"
    {{ $attributes->whereStartsWith('wire:model') }}
    {{ $attributes->whereDoesntStartWith('wire:model')->class('inline-flex w-fit h-10 sm:h-11 items-center rounded-full bg-zinc-100 p-1 shadow-raised outline-offset-2 outline-zinc-900 has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-solid dark:bg-zinc-900 dark:outline-zinc-100') }}
>
    @foreach ([['-', -1, 'Decrease', 'M3.5 8h9'], ['+', 1, 'Increase', 'M3.5 8h9M8 3.5v9']] as [$key, $sign, $action, $path])
        @if ($sign === 1)
            <span x-ref="value" class="relative grid w-10 place-items-center overflow-hidden sm:w-12">
                <input
                    id="{{ $id }}"
                    role="spinbutton"
                    aria-label="{{ $label }}"
                    :aria-valuenow="value"
                    aria-valuemin="{{ $min }}"
                    aria-valuemax="{{ $max }}"
                    inputmode="numeric"
                    autocomplete="off"
                    :value="draft ?? String(value)"
                    x-on:input="draft = $event.target.value.replace(/\D/g, '')"
                    x-on:focus="$event.target.select()"
                    x-on:blur="commitDraft()"
                    x-on:keydown="onKeydown($event)"
                    :class="editing ? 'text-zinc-900 dark:text-zinc-100' : 'text-transparent'"
                    class="col-start-1 row-start-1 w-full bg-transparent text-center text-[15px] font-medium tabular-nums caret-zinc-900 outline-hidden dark:caret-zinc-100"
                />
                <span
                    x-ref="display"
                    x-show="! editing"
                    aria-hidden="true"
                    class="pointer-events-none col-start-1 row-start-1 text-[15px] font-medium tabular-nums text-zinc-900 dark:text-zinc-100"
                ><span x-text="value"></span>@if ($suffix)<span class="text-xs text-zinc-500">{{ $suffix }}</span>@endif</span>
            </span>
        @endif

        <button
            type="button"
            aria-label="{{ __($action) }} {{ Str::lower($label) }}"
            aria-controls="{{ $id }}"
            tabindex="-1"
            :aria-disabled="{{ $sign === 1 ? 'value >= '.(int) $max : 'value <= '.(int) $min }}"
            x-on:pointerdown.prevent="if ($event.button === 0) hold({{ $sign * (int) $step }})"
            x-on:pointerup="stop()"
            x-on:pointerleave="stop()"
            x-on:pointercancel="stop()"
            x-on:contextmenu.prevent
            x-on:click="if ($event.detail === 0) stepBy({{ $sign * (int) $step }})"
            :class="({{ $sign === 1 ? 'value >= '.(int) $max : 'value <= '.(int) $min }}) && 'opacity-35 hover:bg-transparent'"
            class="flex size-8 shrink-0 touch-manipulation sm:size-9 items-center justify-center rounded-full text-zinc-900 outline-hidden select-none transition-[scale,opacity,background-color] duration-150 ease-lab hover:bg-zinc-900/[0.06] active:scale-[0.96] motion-reduce:transition-[opacity,background-color] dark:text-zinc-100 dark:hover:bg-white/[0.08]"
        >
            <svg viewBox="0 0 16 16" aria-hidden="true" class="size-4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="{{ $path }}" /></svg>
        </button>
    @endforeach
</div>
