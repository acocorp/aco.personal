@props([
    'current',
    'total',
])

@php
    $label = __('Step :current of :total', ['current' => $current, 'total' => $total]);
@endphp

<div {{ $attributes->class('space-y-2') }} data-test="steps">
    <p class="eyebrow tabular-nums text-ink-subtle" aria-hidden="true">{{ $label }}</p>
    <x-aco.progress :value="$current / $total * 100" :label="$label" />
</div>
