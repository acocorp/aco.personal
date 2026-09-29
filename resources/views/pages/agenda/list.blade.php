{{-- List view: any period, grouped by day. Where filters by date live. --}}
@php
    $todayKey = now()->toDateString();
@endphp

<div class="space-y-5" data-test="agenda-list">
    <div class="flex flex-wrap items-end gap-3">
        <flux:input type="date" wire:model.live="from" :label="__('From')" size="sm" class="max-w-44" data-test="agenda-from" />
        <flux:input type="date" wire:model.live="to" :label="__('To')" size="sm" class="max-w-44" data-test="agenda-to" />
        <span class="pb-1.5 text-sm tabular-nums text-ink-subtle">{{ trans_choice(':count entry|:count entries', $this->events->count()) }}</span>
    </div>

    @forelse ($this->eventsByDay as $key => $dayEvents)
        @php
            $date = Illuminate\Support\Facades\Date::parse($key);
        @endphp

        <section wire:key="list-{{ $key }}" class="grid gap-2 sm:grid-cols-[8rem_minmax(0,1fr)]">
            <h3 class="sm:pt-2.5">
                <button type="button" wire:click="showDay('{{ $key }}')" @class([
                    'text-sm font-medium first-letter:uppercase hover:underline focus-ring',
                    'text-ink' => $key === $todayKey,
                    'text-ink-muted' => $key !== $todayKey,
                ])>{{ $date->translatedFormat('D, d/m') }}@if ($key === $todayKey) · {{ __('Today') }}@endif</button>
            </h3>

            <x-kronofit.rows>
                @foreach ($dayEvents as $event)
                    @php
                        $description = match ($event->layer) {
                            App\Enums\AgendaLayer::Sessions => collect([$event->appointment->status->label(), $this->showsPersonals && ! $personalFilter ? $event->appointment->personal?->name : null])->filter()->implode(' · '),
                            App\Enums\AgendaLayer::PhaseStarts => __('Phase :name starts', ['name' => $event->program->name]),
                            App\Enums\AgendaLayer::PhaseEnds => __('Phase :name ends', ['name' => $event->program->name]).($event->attention ? ' · '.__('needs renewal') : ''),
                            App\Enums\AgendaLayer::NewStudents => __('Student registered'),
                        };
                    @endphp

                    <x-kronofit.row
                        dense
                        :action="$event->appointment ? 'open(\''.$event->appointment->ulid.'\')' : null"
                        :href="$event->appointment ? null : ($event->program ? route('programs.show', ['student' => $event->student, 'program' => $event->program]) : route('students.show', $event->student))"
                        wire:key="{{ $event->key }}"
                        :class="$event->attention ? 'bg-amber-500/6' : ''"
                        :data-test="$event->appointment ? 'appointment' : 'agenda-event'"
                    >
                        <x-slot:leading>
                            <div class="flex w-28 items-center gap-2.5">
                                @if ($event->appointment)
                                    <x-kronofit.status-icon :status="$event->appointment->status" />
                                @else
                                    <x-agenda.dot :layer="$event->layer" :attention="$event->attention" class="mx-0.5" />
                                @endif
                                <span class="text-xs tabular-nums text-ink-subtle">
                                    {{ $event->isTimed() ? $event->startsAt->format('H:i').'–'.$event->endsAt->format('H:i') : __('All day') }}
                                </span>
                            </div>
                        </x-slot:leading>

                        {{ $event->title }}

                        <x-slot:meta>
                            <span @class(['font-medium text-warning' => $event->attention])>{{ $description }}</span>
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
        </section>
    @empty
        <x-kronofit.empty-state icon="calendar" :title="__('Nothing in this period.')" :description="__('Change the dates or turn on more of what to show above.')" data-test="agenda-empty" />
    @endforelse
</div>
