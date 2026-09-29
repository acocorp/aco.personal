{{-- By a phase's name: "Current phase" on the one the student trains with today, standing in for "Ongoing"; otherwise its status. --}}
@php
    $status = $phase->status();
@endphp
@if ($isCurrent)
    <x-kronofit.badge tone="success" icon="play" data-test="phase-current-badge">{{ __('Current phase') }}</x-kronofit.badge>
@endif
@unless ($isCurrent && $status === App\Enums\ProgramStatus::Active)
    <x-kronofit.status :value="$status" />
@endunless
