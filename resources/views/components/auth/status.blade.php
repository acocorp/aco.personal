{{-- A confirmation from the server (reset link sent, and so on). --}}
@props(['status'])

@if ($status)
    <x-aco.alert tone="success" {{ $attributes }}>{{ $status }}</x-aco.alert>
@endif
