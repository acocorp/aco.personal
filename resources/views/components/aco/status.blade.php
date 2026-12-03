@props(['value', 'icon' => false])

<x-aco.badge :tone="$value->tone()" {{ $attributes }}>
    @if ($icon)
        <x-aco.status-icon :status="$value" class="-ms-0.5 size-2.5" />
    @endif
    {{ $value->label() }}
</x-aco.badge>
