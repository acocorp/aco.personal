{{--
    One agenda entry on a single line. Sessions open their modal; phases and
    students link to their page. A phase end that needs renewing stands out.
--}}
@props(['event'])

@php
    $text = match ($event->layer) {
        App\Enums\AgendaLayer::Sessions => $event->startsAt->format('H:i').' '.$event->title,
        App\Enums\AgendaLayer::PhaseStarts => __('Starts: :name', ['name' => $event->title]),
        App\Enums\AgendaLayer::PhaseEnds => __('Ends: :name', ['name' => $event->title]),
        App\Enums\AgendaLayer::NewStudents => __('Joined: :name', ['name' => $event->title]),
    };
    $base = 'relative flex w-full min-w-0 items-center gap-1.5 rounded px-1.5 text-start text-xs leading-5 text-ink-muted transition-colors focus-ring';
@endphp

@if ($event->appointment)
    @php $canceled = $event->appointment->status === App\Enums\AppointmentStatus::Canceled; @endphp
    <button
        type="button"
        wire:click="open('{{ $event->appointment->ulid }}')"
        title="{{ $text }}"
        {{ $attributes->class([$base, 'hover:bg-selected hover:text-ink']) }}
        data-test="appointment"
    >
        <x-kronofit.status-icon :status="$event->appointment->status" class="size-2.5" />
        <span @class(['truncate', 'line-through opacity-60' => $canceled])>{{ $text }}</span>
        <span class="sr-only">{{ $event->appointment->status->label() }}</span>
    </button>
@else
    <a
        href="{{ $event->program ? route('programs.show', ['student' => $event->student, 'program' => $event->program]) : route('students.show', $event->student) }}"
        wire:navigate
        title="{{ $event->program ? $event->program->name.' · '.$event->title : $text }}"
        {{ $attributes->class([
            $base,
            'bg-amber-500/15 font-medium text-ink hover:bg-amber-500/25' => $event->attention,
            'hover:bg-selected hover:text-ink' => ! $event->attention,
        ]) }}
        data-test="agenda-event"
    >
        @if ($event->attention)
            <flux:icon.exclamation-triangle variant="micro" class="size-3 shrink-0 text-warning" />
        @else
            <x-agenda.dot :layer="$event->layer" />
        @endif
        <span class="truncate">{{ $text }}</span>
    </a>
@endif
