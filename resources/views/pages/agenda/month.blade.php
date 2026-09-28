{{-- Month view: six weeks from the Monday before the 1st. Phones show dots; a tap opens the day. --}}
@php
    $month = Illuminate\Support\Facades\Date::parse($day)->month;
    $todayKey = now()->toDateString();
@endphp

<div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="agenda-month">
    <div class="grid grid-cols-7 border-b border-zinc-200 bg-zinc-50 text-xs font-medium text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900">
        @foreach (range(0, 6) as $offset)
            <div class="px-2 py-1.5 text-center capitalize sm:text-start">{{ $periodStart->copy()->addDays($offset)->translatedFormat('D') }}</div>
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
                'relative min-h-16 border-zinc-200 p-1 sm:min-h-28 dark:border-zinc-700',
                'border-e' => $offset % 7 !== 6,
                'border-b' => $offset < 35,
                'bg-zinc-50/70 dark:bg-white/[0.02]' => $date->month !== $month,
            ])>
                {{-- The empty space schedules a session there; on phones it opens the day instead. --}}
                <button type="button" wire:click="create('{{ $key }}')" class="absolute inset-0 hidden transition hover:bg-zinc-50 sm:block dark:hover:bg-white/5" aria-label="{{ __('New session on :date', ['date' => $date->format('d/m')]) }}"></button>
                <button type="button" wire:click="showDay('{{ $key }}')" class="absolute inset-0 sm:hidden" aria-label="{{ __('See :date', ['date' => $date->format('d/m')]) }}"></button>

                <div class="pointer-events-none relative flex justify-center sm:justify-start">
                    <button
                        type="button"
                        wire:click="showDay('{{ $key }}')"
                        aria-label="{{ __('See :date', ['date' => $date->format('d/m')]) }}"
                        @class([
                            'pointer-events-auto grid size-6 place-items-center rounded-full text-xs tabular-nums transition',
                            'bg-zinc-900 font-semibold text-white dark:bg-white dark:text-zinc-900' => $key === $todayKey,
                            'hover:bg-zinc-200 dark:hover:bg-zinc-700' => $key !== $todayKey,
                            'text-zinc-400' => $key !== $todayKey && $date->month !== $month,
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
                            <button type="button" wire:click="showDay('{{ $key }}')" class="px-1.5 text-xs font-medium text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                                {{ __('+:count more', ['count' => $dayEvents->count() - 3]) }}
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
