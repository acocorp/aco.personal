{{--
    A trend in a line, next to the numbers it summarizes (the numbers stay in text:
    the line only shows the shape). values: oldest first. The latest point is marked.
--}}
@props([
    'values' => [],
    'label',
    'width' => 88,
    'height' => 24,
])

@php
    $values = array_values(array_map('floatval', $values));
    $pad = 3;
    $min = $values ? min($values) : 0;
    $max = $values ? max($values) : 0;
    $span = $max - $min ?: 1;
    $step = count($values) > 1 ? ($width - 2 * $pad) / (count($values) - 1) : 0;
    $points = array_map(fn (float $value, int $index) => [
        round($pad + $index * $step, 2),
        // A flat series sits in the middle instead of on the floor.
        round($max === $min ? $height / 2 : $height - $pad - ($value - $min) / $span * ($height - 2 * $pad), 2),
    ], $values, array_keys($values));
    $last = end($points);
@endphp

<svg
    role="img"
    aria-label="{{ $label }}"
    width="{{ $width }}"
    height="{{ $height }}"
    viewBox="0 0 {{ $width }} {{ $height }}"
    {{ $attributes->class('shrink-0 overflow-visible text-ink') }}
>
    @if (count($points) > 1)
        <polyline
            points="{{ collect($points)->map(fn ($point) => implode(',', $point))->implode(' ') }}"
            fill="none"
            stroke="currentColor"
            stroke-opacity="0.55"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    @endif
    @if ($last)
        <circle cx="{{ $last[0] }}" cy="{{ $last[1] }}" r="3" fill="currentColor" stroke="var(--aco-surface)" stroke-width="2" />
    @endif
</svg>
