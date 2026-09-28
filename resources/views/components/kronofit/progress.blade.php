{{-- A thin bar for how far along something is (a phase, the day's sessions). value: 0 to 100. --}}
@props([
    'value' => 0,
    'label',
    'tone' => 'neutral',
])

@php($value = max(0, min(100, (int) round($value))))

<div
    role="progressbar"
    aria-label="{{ $label }}"
    aria-valuenow="{{ $value }}"
    aria-valuemin="0"
    aria-valuemax="100"
    {{ $attributes->class('h-1 w-full overflow-hidden rounded-full bg-selected') }}
>
    <div
        @class([
            'h-full rounded-full transition-[width] duration-500 ease-fluid',
            'bg-ink' => $tone === 'neutral',
            'bg-lime-500' => $tone === 'success',
            'bg-amber-500' => $tone === 'warning',
            'bg-red-500' => $tone === 'danger',
            'bg-sky-500' => $tone === 'info',
        ])
        style="width: {{ $value }}%"
    ></div>
</div>
