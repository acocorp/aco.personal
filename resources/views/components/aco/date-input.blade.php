@props([
    'label' => null,
    'min' => null,
    'max' => null,
    'size' => null,
])

@php
    $model = $attributes->whereStartsWith('wire:model')->first();
    $field = $attributes->whereDoesntStartWith(['wire:model', 'wire:key'])->merge([
        'placeholder' => __('dd/mm/yyyy'),
        'autocomplete' => 'off',
    ]);
@endphp

<div x-data="acoDateInput" x-modelable="value" {{ $attributes->whereStartsWith(['wire:model', 'wire:key']) }} class="contents">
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
        :attributes="$field"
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
