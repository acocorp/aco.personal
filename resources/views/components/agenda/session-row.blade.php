{{--
    A session in a list of the day (dashboard, agenda's day): time, status, student,
    and what to do next. Scheduled sessions can be marked done or missed right here
    (the page uses the MarksAppointments trait); past ones without a log offer "Log workout".
    action: what a click on the row does (e.g. open the session); otherwise the student opens.
--}}
@props([
    'appointment',
    'action' => null,
    'personal' => false,
])

@php
    $status = $appointment->status;
    $scheduled = $status === App\Enums\AppointmentStatus::Scheduled;
    $canceled = $status === App\Enums\AppointmentStatus::Canceled;
    $canLog = ! $canceled && ! $appointment->session && $appointment->starts_at->lte(now()->endOfDay());
@endphp

<x-kronofit.row
    :action="$action"
    :href="$action || ! $appointment->student ? null : route('students.show', $appointment->student)"
    {{ $attributes->merge(['data-test' => 'session-row']) }}
>
    <x-slot:leading>
        <div class="flex w-16 items-center gap-2.5 sm:w-28">
            <x-kronofit.status-icon :status="$status" />
            <span @class(['text-[13px] whitespace-nowrap tabular-nums', 'text-ink' => ! $canceled, 'text-ink-subtle line-through' => $canceled])>
                {{ $appointment->starts_at->format('H:i') }}<span class="text-ink-subtle max-sm:hidden">–{{ $appointment->ends_at->format('H:i') }}</span>
            </span>
        </div>
    </x-slot:leading>

    <span @class(['line-through opacity-60' => $canceled])>{{ $appointment->student?->name }}</span>

    <x-slot:meta>
        <x-kronofit.meta :items="[
            $status->label(),
            $appointment->session ? __('Workout logged: :workout', ['workout' => $appointment->session->workout_label]) : null,
            $personal ? $appointment->personal?->name : null,
        ]" />
    </x-slot:meta>

    @can('update', $appointment)
        <x-slot:trailing>
            @if ($scheduled)
                <x-kronofit.icon-button icon="check" :label="__('Mark as done')" wire:click="mark('{{ $appointment->ulid }}', 'done')" data-test="mark-done" />
                <x-kronofit.icon-button icon="minus-circle" :label="__('Mark as missed')" wire:click="mark('{{ $appointment->ulid }}', 'missed')" data-test="mark-missed" />
            @endif
            @if ($canLog)
                <flux:button size="sm" icon="clipboard-document-check" :href="route('sessions.create', ['student' => $appointment->student, 'agenda' => $appointment->ulid])" wire:navigate class="max-sm:hidden" data-test="session-row-log">
                    {{ __('Log workout') }}
                </flux:button>
                <x-kronofit.icon-button icon="clipboard-document-check" :label="__('Log workout')" :href="route('sessions.create', ['student' => $appointment->student, 'agenda' => $appointment->ulid])" wire:navigate class="sm:hidden" />
            @endif
        </x-slot:trailing>
    @endcan
</x-kronofit.row>
