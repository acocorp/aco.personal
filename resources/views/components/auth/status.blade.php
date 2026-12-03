@props(['status'])

@if ($status)
    <x-aco.alert tone="success" {{ $attributes }}>{{ $status }}</x-aco.alert>
@endif
