{{--
    A date typed as dd/mm/aaaa, with a calendar button, whatever language the browser
    speaks: a native date input follows it, so an English Chrome shows 11/28/2026.
    Bind with wire:model (the value stays Y-m-d). min and max (Y-m-d) limit the
    calendar; the rest (label, size, required, class, data-test…) goes to the field.
    Alt + ↓ opens the calendar from the keyboard.
--}}
@props([
    'label' => null,
    'min' => null,
    'max' => null,
    'size' => null,
])

@php
    $wrapper = $attributes->whereStartsWith(['wire:model', 'wire:key']);
    $model = $attributes->whereStartsWith('wire:model')->first();
    // Flux's compiler only spreads a bag named $attributes onto its components.
    $attributes = $attributes->whereDoesntStartWith(['wire:model', 'wire:key'])->merge([
        'placeholder' => __('dd/mm/yyyy'),
        'autocomplete' => 'off',
    ]);
@endphp

<div x-data="acoDateInput" x-modelable="value" {{ $wrapper }} class="contents">
    <flux:input
        :name="$model"
        :label="$label"
        :size="$size"
        mask="99/99/9999"
        inputmode="numeric"
        x-ref="text"
        x-on:input="typed()"
        x-on:blur="settle()"
        x-on:keydown.alt.down.prevent="openCalendar()"
        {{ $attributes }}
    >
        <x-slot name="iconTrailing">
            <span class="relative -me-1 flex">
                <flux:button
                    :size="in_array($size, ['sm', 'xs']) ? 'xs' : 'sm'"
                    variant="subtle"
                    square
                    icon="calendar"
                    tabindex="-1"
                    :aria-label="__('Open calendar')"
                    x-on:click="openCalendar()"
                />
                {{-- Under the button, so the calendar opens there. --}}
                <input
                    type="date"
                    x-ref="native"
                    x-on:change="picked()"
                    @if ($min) min="{{ $min }}" @endif
                    @if ($max) max="{{ $max }}" @endif
                    tabindex="-1"
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 size-full opacity-0"
                />
            </span>
        </x-slot>
    </flux:input>
</div>
