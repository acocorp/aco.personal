@props([
    'appointment',
    'action' => null,
    'trainer' => false,
])

@php
    $status = $appointment->status;
    $scheduled = $status === App\Enums\AppointmentStatus::Scheduled;
    $canceled = $status === App\Enums\AppointmentStatus::Canceled;
    $canLog = ! $canceled && ! $appointment->session && $appointment->starts_at->lte(now()->endOfDay());
@endphp

<x-aco.row
    :action="$action"
    :href="$action || ! $appointment->student ? null : route('students.show', $appointment->student)"
    {{ $attributes->merge(['data-test' => 'session-row']) }}
>
    <x-slot:leading>
        <div class="flex w-20 items-center gap-2.5 sm:w-24">
            <x-aco.status-icon :status="$status" />
            <span @class(['grid leading-none whitespace-nowrap', 'line-through opacity-60' => $canceled])>
                <span class="headline text-[1.375rem] text-ink">{{ $appointment->starts_at->format('H:i') }}</span>
                <span class="mt-1 text-[11.5px] tabular-nums text-ink-subtle">{{ __('until :time', ['time' => $appointment->ends_at->format('H:i')]) }}</span>
            </span>
        </div>
    </x-slot:leading>

    <span @class(['line-through opacity-60' => $canceled])>{{ $appointment->student?->name }}</span>

    <x-slot:meta>
        <x-aco.meta :items="[
            $status->label(),
            $appointment->session ? __('Workout logged: :workout', ['workout' => $appointment->session->workout_label]) : null,
            $trainer ? $appointment->trainer?->name : null,
        ]" />
    </x-slot:meta>

    @can('update', $appointment)
        <x-slot:trailing>
            @if ($scheduled)
                <x-aco.icon-button icon="check" :label="__('Mark as done')" wire:click="mark('{{ $appointment->ulid }}', 'done')" data-test="mark-done" />
                <x-aco.icon-button icon="minus-circle" :label="__('Mark as missed')" wire:click="mark('{{ $appointment->ulid }}', 'missed')" data-test="mark-missed" />
            @endif
            @if ($canLog)
                <flux:button size="sm" icon="clipboard-document-check" :href="route('sessions.create', ['student' => $appointment->student, 'agenda' => $appointment->ulid])" wire:navigate class="max-sm:hidden" data-test="session-row-log">
                    {{ __('Log workout') }}
                </flux:button>
                <x-aco.icon-button icon="clipboard-document-check" :label="__('Log workout')" :href="route('sessions.create', ['student' => $appointment->student, 'agenda' => $appointment->ulid])" wire:navigate class="sm:hidden" />
            @endif
        </x-slot:trailing>
    @endcan
</x-aco.row>
