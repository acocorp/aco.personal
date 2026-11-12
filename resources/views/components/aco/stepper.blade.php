{{--
    Ported from xevrion/ui-lab (number-stepper), MIT © 2026 Yash Bavadiya.
    A number with − and + on each side: hold to repeat faster, arrows, Page Up/Down,
    Home/End, or type it. Bind with wire:model. size: md (forms) or sm (dense rows).
--}}
@props([
    'label',
    'min' => 0,
    'max' => 99,
    'step' => 1,
    'suffix' => null,
    'size' => 'md',
])

@php($id = 'stepper-'.Str::random(8))

<div
    x-data="acoStepper({ min: {{ (int) $min }}, max: {{ (int) $max }}, step: {{ (int) $step }} })"
    x-modelable="value"
    {{ $attributes->whereStartsWith('wire:model') }}
    {{ $attributes->whereDoesntStartWith('wire:model')->class([
        'inline-flex w-fit items-center rounded-lg border border-line bg-surface-2 p-0.5 outline-offset-2 outline-focus has-[input:focus-visible]:outline-2',
        'h-10' => $size === 'md',
        'h-8' => $size === 'sm',
    ]) }}
>
    @foreach ([['-', -1, 'Decrease', 'M3.5 8h9'], ['+', 1, 'Increase', 'M3.5 8h9M8 3.5v9']] as [$key, $sign, $action, $path])
        @if ($sign === 1)
            <span x-ref="value" @class(['relative grid place-items-center overflow-hidden', 'w-11' => $size === 'md', 'w-9' => $size === 'sm'])>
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
                    :class="editing ? 'text-ink' : 'text-transparent'"
                    class="col-start-1 row-start-1 w-full bg-transparent text-center text-sm font-medium tabular-nums caret-ink outline-hidden"
                />
                <span
                    x-ref="display"
                    x-show="! editing"
                    aria-hidden="true"
                    class="pointer-events-none col-start-1 row-start-1 text-sm font-medium tabular-nums text-ink"
                ><span x-text="value"></span>@if ($suffix)<span class="text-xs text-ink-subtle">{{ $suffix }}</span>@endif</span>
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
            @class([
                'flex shrink-0 touch-manipulation items-center justify-center rounded-md text-ink-muted outline-hidden select-none transition-[scale,opacity,background-color,color] duration-150 ease-fluid hover:bg-hover hover:text-ink active:scale-[0.94] motion-reduce:transition-[opacity,background-color]',
                'size-9' => $size === 'md',
                'size-7' => $size === 'sm',
            ])
        >
            <svg viewBox="0 0 16 16" aria-hidden="true" class="size-3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="{{ $path }}" /></svg>
        </button>
    @endforeach
</div>
