{{-- One phase in the Phases tab (students.phases-panel): the card opens its drawer, Open goes to its page. --}}
@php
    $status = $phase->status();
@endphp
<x-workout.phase-card
    :workouts="$phase->workouts"
    :title="$phase->name"
    :action="'open(\''.$phase->ulid.'\')'"
    :meta="[
        $phase->starts_on->format('d/m').' – '.$phase->ends_on->format('d/m/Y'),
        $phase->lengthLabel(),
        trans_choice(':count workout|:count workouts', $phase->workouts->count()),
        in_array($status, [App\Enums\ProgramStatus::Active, App\Enums\ProgramStatus::Expiring], true) ? trans_choice(':count day left|:count days left', $phase->daysLeft()) : null,
        $phase->source(),
    ]"
    :author="$phase->author"
    :created-at="$phase->created_at"
    wire:key="phase-{{ $phase->ulid }}"
    data-test="student-phase"
>
    <x-slot:badges>
        @include('pages.students.phase-badges', ['phase' => $phase, 'isCurrent' => $isCurrent])
    </x-slot:badges>

    <x-slot:actions>
        <flux:button size="sm" :href="route('programs.show', ['student' => $student, 'program' => $phase])" wire:navigate class="max-sm:hidden" data-test="student-phase-open">{{ __('Open') }}</flux:button>
    </x-slot:actions>
</x-workout.phase-card>
