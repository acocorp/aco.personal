{{-- List view: any period, grouped by day. The phone default, and where filters by date live. --}}
@php $todayKey = now()->toDateString(); @endphp

<div class="space-y-4" data-test="agenda-list">
    <div class="flex flex-wrap items-end gap-3">
        <flux:input type="date" wire:model.live="from" :label="__('From')" class="max-w-44" data-test="agenda-from" />
        <flux:input type="date" wire:model.live="to" :label="__('To')" class="max-w-44" data-test="agenda-to" />
        <flux:text class="pb-2.5 text-sm">{{ trans_choice(':count entry|:count entries', $this->events->count()) }}</flux:text>
    </div>

    @forelse ($this->eventsByDay as $key => $dayEvents)
        @php $date = Illuminate\Support\Facades\Date::parse($key); @endphp

        <section wire:key="list-{{ $key }}" class="grid gap-2 sm:grid-cols-[7.5rem_minmax(0,1fr)]">
            <h3 @class([
                'text-sm font-medium first-letter:uppercase sm:pt-2.5',
                'text-zinc-900 dark:text-zinc-100' => $key === $todayKey,
                'text-zinc-500' => $key !== $todayKey,
            ])>
                {{ $date->translatedFormat('D, d/m') }}@if ($key === $todayKey) · {{ __('Today') }}@endif
            </h3>

            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($dayEvents as $event)
                    @php
                        $description = match ($event->layer) {
                            App\Enums\AgendaLayer::Sessions => collect([$event->appointment->status->label(), $this->showsPersonals && ! $personalFilter ? $event->appointment->personal?->name : null])->filter()->implode(' · '),
                            App\Enums\AgendaLayer::PhaseStarts => __('Phase :name starts', ['name' => $event->program->name]),
                            App\Enums\AgendaLayer::PhaseEnds => __('Phase :name ends', ['name' => $event->program->name]).($event->attention ? ' · '.__('needs renewal') : ''),
                            App\Enums\AgendaLayer::NewStudents => __('Student registered'),
                        };
                    @endphp

                    <li wire:key="{{ $event->key }}" @class(['flex items-center gap-3 px-3 py-2.5', 'bg-amber-50 dark:bg-amber-500/10' => $event->attention])>
                        <span class="w-20 shrink-0 text-xs tabular-nums text-zinc-500 sm:w-24">
                            {{ $event->isTimed() ? $event->startsAt->format('H:i').'–'.$event->endsAt->format('H:i') : __('All day') }}
                        </span>

                        @if ($event->appointment)
                            <x-lab.status-badge :status="$event->appointment->status" />
                        @else
                            <x-agenda.dot :layer="$event->layer" :attention="$event->attention" />
                        @endif

                        @if ($event->appointment)
                            <button type="button" wire:click="open('{{ $event->appointment->ulid }}')" class="min-w-0 flex-1 text-start" data-test="appointment">
                                <span class="block truncate text-sm font-medium">{{ $event->title }}</span>
                                <span class="block truncate text-xs text-zinc-500">{{ $description }}</span>
                            </button>
                        @else
                            <a href="{{ $event->program ? route('programs.show', ['student' => $event->student, 'program' => $event->program]) : route('students.show', $event->student) }}" wire:navigate class="min-w-0 flex-1" data-test="agenda-event">
                                <span class="block truncate text-sm font-medium">{{ $event->title }}</span>
                                <span @class(['block truncate text-xs', 'font-medium text-amber-800 dark:text-amber-300' => $event->attention, 'text-zinc-500' => ! $event->attention])>{{ $description }}</span>
                            </a>
                        @endif

                        @if ($event->attention)
                            @can('update', $event->program)
                                <flux:button size="xs" variant="primary" icon="arrow-path" wire:click="renewPhase('{{ $event->program->ulid }}')" wire:confirm="{{ __('Create the next phase of :name with the same workouts?', ['name' => $event->title]) }}">{{ __('Renew') }}</flux:button>
                            @endcan
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700" data-test="agenda-empty">
            <flux:heading>{{ __('Nothing in this period.') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Change the dates or turn on more of what to show above.') }}</flux:text>
        </div>
    @endforelse
</div>
