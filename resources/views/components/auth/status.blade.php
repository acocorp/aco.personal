{{-- A confirmation from the server (reset link sent, and so on). --}}
@props(['status'])

@if ($status)
    <x-kronofit.alert tone="success" {{ $attributes }}>{{ $status }}</x-kronofit.alert>
@endif
