{{-- Month view: six weeks from the Monday before the 1st. Phones show dots; a tap opens the day. --}}
@php
    $month = Illuminate\Support\Facades\Date::parse($day)->month;
    $todayKey = now()->toDateString();
@endphp

<div class="overflow-hidden rounded-lg border border-line bg-surface" data-test="agenda-month">
    <div class="grid grid-cols-7 border-b border-line bg-surface-2">
        @foreach (range(0, 6) as $offset)
            <div class="eyebrow px-2 py-1.5 text-center sm:text-start">{{ $periodStart->copy()->addDays($offset)->translatedFormat('D') }}</div>
        @endforeach
    </div>

    <div class="grid grid-cols-7">
        @foreach (range(0, 41) as $offset)
            @php
                $date = $periodStart->copy()->addDays($offset);
                $key = $date->toDateString();
                $dayEvents = $this->eventsByDay->get($key, collect());
            @endphp

            <div wire:key="month-{{ $key }}" @class([
                'relative min-h-16 border-line p-1 sm:min-h-28',
                'border-e' => $offset % 7 !== 6,
                'border-b' => $offset < 35,
                'bg-canvas/60' => $date->month !== $month,
            ])>
                {{-- The empty space schedules a session there; on phones it opens the day instead. --}}
                <button type="button" wire:click="$dispatch('new-appointment', { date: '{{ $key }}' })" class="absolute inset-0 hidden transition-colors hover:bg-hover sm:block" aria-label="{{ __('New session on :date', ['date' => $date->format('d/m')]) }}"></button>
                <button type="button" wire:click="showDay('{{ $key }}')" class="absolute inset-0 sm:hidden" aria-label="{{ __('See :date', ['date' => $date->format('d/m')]) }}"></button>

                <div class="pointer-events-none relative flex justify-center sm:justify-start">
                    <button
                        type="button"
                        wire:click="showDay('{{ $key }}')"
                        aria-label="{{ __('See :date', ['date' => $date->format('d/m')]) }}"
                        @class([
                            'pointer-events-auto grid size-6 place-items-center rounded-md text-xs tabular-nums transition-colors focus-ring',
                            'bg-ink font-semibold text-canvas' => $key === $todayKey,
                            'text-ink-muted hover:bg-selected hover:text-ink' => $key !== $todayKey && $date->month === $month,
                            'text-ink-subtle/70 hover:bg-selected' => $key !== $todayKey && $date->month !== $month,
                        ])
                    >{{ $date->day }}</button>
                </div>

                @if ($dayEvents->isNotEmpty())
                    <div class="pointer-events-none relative mt-1 flex flex-wrap justify-center gap-0.5 sm:hidden">
                        @foreach ($dayEvents->take(4) as $event)
                            <x-agenda.dot :layer="$event->layer" :attention="$event->attention" wire:key="dot-{{ $event->key }}" />
                        @endforeach
                    </div>

                    <div class="relative mt-1 hidden space-y-0.5 sm:block">
                        @foreach ($dayEvents->take(3) as $event)
                            <x-agenda.chip :event="$event" wire:key="{{ $event->key }}" />
                        @endforeach
                        @if ($dayEvents->count() > 3)
                            <button type="button" wire:click="showDay('{{ $key }}')" class="px-1.5 text-xs font-medium text-ink-subtle hover:text-ink focus-ring">
                                {{ __('+:count more', ['count' => $dayEvents->count() - 3]) }}
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
