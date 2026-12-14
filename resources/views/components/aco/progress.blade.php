@props([
    'value' => 0,
    'label',
    'tone' => 'neutral',
])

@php
    $value = max(0, min(100, (int) round($value)));
    $tone = App\Enums\Tone::of($tone) ?? App\Enums\Tone::Neutral;
@endphp

<div
    role="progressbar"
    aria-label="{{ $label }}"
    aria-valuenow="{{ $value }}"
    aria-valuemin="0"
    aria-valuemax="100"
    {{ $attributes->class('h-1.5 w-full overflow-hidden rounded-full bg-selected') }}
>
    <div
        @class([
            'h-full rounded-full transition-[width] duration-500 ease-fluid',
            $tone->bar(),
        ])
        style="width: {{ $value }}%"
    ></div>
</div>
