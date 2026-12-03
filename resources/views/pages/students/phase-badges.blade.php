@php
    $status = $phase->status();
@endphp
@if ($isCurrent)
    <x-aco.badge tone="success" icon="play" data-test="phase-current-badge">{{ __('Current phase') }}</x-aco.badge>
@endif
@unless ($isCurrent && $status === App\Enums\ProgramStatus::Active)
    <x-aco.status :value="$status" />
@endunless
