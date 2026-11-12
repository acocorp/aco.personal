{{-- By a phase's name: "Current phase" on the one the student trains with today, standing in for "Ongoing"; otherwise its status. --}}
@php
    $status = $phase->status();
@endphp
@if ($isCurrent)
    <x-aco.badge tone="success" icon="play" data-test="phase-current-badge">{{ __('Current phase') }}</x-aco.badge>
@endif
@unless ($isCurrent && $status === App\Enums\ProgramStatus::Active)
    <x-aco.status :value="$status" />
@endunless
