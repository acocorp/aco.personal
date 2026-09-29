{{--
    Day view: what the personal runs today, in order, each session with its next
    step right on the row (mark done or missed, log the workout); the day's phase
    starts, ends and new students beside it. The phone default.
--}}
@php
    $dayEvents = $this->eventsByDay->get($periodStart->toDateString(), collect());
    $sessions = $dayEvents->filter->isTimed();
    $markers = $dayEvents->reject->isTimed();
    $open = $sessions->reject(fn ($event) => $event->appointment->status === App\Enums\AppointmentStatus::Canceled);
    $done = $open->filter(fn ($event) => $event->appointment->status === App\Enums\AppointmentStatus::Done)->count();
@endphp

<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]" data-test="agenda-day">
    <x-kronofit.section :title="__('Sessions')" :count="$sessions->count()">
        <x-slot:actions>
            @if ($open->isNotEmpty())
                <span class="text-xs text-ink-subtle">{{ __(':done of :total done', ['done' => $done, 'total' => $open->count()]) }}</span>
                <x-kronofit.progress :value="$done / $open->count() * 100" tone="success" :label="__(':done of :total done', ['done' => $done, 'total' => $open->count()])" class="w-20" />
            @endif
        </x-slot:actions>

        @if ($sessions->isEmpty())
            <x-kronofit.empty-state icon="calendar" :title="__('No sessions on this day.')" :description="__('Schedule one, or move to another day.')" data-test="agenda-day-empty">
                <x-slot:actions>
                    <flux:button size="sm" icon="plus" wire:click="create('{{ $periodStart->toDateString() }}')">{{ __('New session') }}</flux:button>
                </x-slot:actions>
            </x-kronofit.empty-state>
        @else
            <x-kronofit.rows>
                @foreach ($sessions as $event)
                    <x-agenda.session-row
                        :appointment="$event->appointment"
                        :action="'open(\''.$event->appointment->ulid.'\')'"
                        :personal="$this->showsPersonals && ! $personalFilter"
                        wire:key="{{ $event->key }}"
                        data-test="appointment"
                    />
                @endforeach
            </x-kronofit.rows>
        @endif
    </x-kronofit.section>

    <x-kronofit.section :title="__('Also on this day')">
        @if ($markers->isEmpty())
            <p class="text-sm text-ink-subtle">{{ __('No phase starts or ends, no new students.') }}</p>
        @else
            <x-kronofit.rows>
                @foreach ($markers as $event)
                    <x-kronofit.row
                        dense
                        :href="$event->program ? route('programs.show', ['student' => $event->student, 'program' => $event->program]) : route('students.show', $event->student)"
                        wire:key="{{ $event->key }}"
                        data-test="agenda-event"
                    >
                        <x-slot:leading><x-agenda.dot :layer="$event->layer" :attention="$event->attention" /></x-slot:leading>
                        {{ $event->title }}
                        <x-slot:meta>
                            {{ match ($event->layer) {
                                App\Enums\AgendaLayer::PhaseStarts => __('Phase :name starts', ['name' => $event->program->name]),
                                App\Enums\AgendaLayer::PhaseEnds => __('Phase :name ends', ['name' => $event->program->name]).($event->attention ? ' · '.__('needs renewal') : ''),
                                default => __('Student registered'),
                            } }}
                        </x-slot:meta>
                        @if ($event->attention)
                            @can('update', $event->program)
                                <x-slot:trailing>
                                    <flux:button size="xs" icon="document-duplicate" wire:click="renewPhase('{{ $event->program->ulid }}')" wire:kf-confirm.safe="{{ __('Create the next phase of :name with the same workouts?', ['name' => $event->title]) }}" data-confirm-label="{{ __('Clone') }}">{{ __('Clone') }}</flux:button>
                                </x-slot:trailing>
                            @endcan
                        @endif
                    </x-kronofit.row>
                @endforeach
            </x-kronofit.rows>
        @endif
    </x-kronofit.section>
</div>
