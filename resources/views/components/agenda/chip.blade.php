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
    $base = 'relative flex w-full min-w-0 items-center gap-1.5 rounded-md px-1.5 text-start text-xs leading-5 transition';
@endphp

@if ($event->appointment)
    @php($canceled = $event->appointment->status === App\Enums\AppointmentStatus::Canceled)
    <button
        type="button"
        wire:click="open('{{ $event->appointment->ulid }}')"
        title="{{ $text }}"
        {{ $attributes->class([$base, 'hover:bg-zinc-100 dark:hover:bg-zinc-800']) }}
        data-test="appointment"
    >
        <x-lab.status-badge :status="$event->appointment->status" class="size-2.5" />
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
            'bg-amber-100 font-medium text-amber-950 hover:bg-amber-200 dark:bg-amber-500/20 dark:text-amber-50 dark:hover:bg-amber-500/30' => $event->attention,
            'hover:bg-zinc-100 dark:hover:bg-zinc-800' => ! $event->attention,
        ]) }}
        data-test="agenda-event"
    >
        @if ($event->attention)
            <flux:icon.exclamation-triangle variant="micro" class="size-3 shrink-0 text-amber-600 dark:text-amber-300" />
        @else
            <x-agenda.dot :layer="$event->layer" />
        @endif
        <span class="truncate">{{ $text }}</span>
    </a>
@endif
