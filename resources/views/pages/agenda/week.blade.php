{{--
    Week view: day markers on top, sessions on an hour grid below. Clicking an
    empty slot schedules a session at that half hour; overlapping sessions share
    the column side by side. Scrolls sideways on phones.
--}}
@php
    [$firstHour, $lastHour] = $this->hours();
    $hourHeight = $this::HOUR_HEIGHT;
    $todayKey = now()->toDateString();
    $days = collect(range(0, 6))->map(fn (int $offset) => $periodStart->copy()->addDays($offset));
    $minutesToPixels = fn (int $minutes) => $minutes * $hourHeight / 60;
@endphp

<div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="agenda-week">
    <div class="min-w-[44rem]">
        <div class="grid grid-cols-[3.5rem_repeat(7,minmax(0,1fr))] border-b border-zinc-200 dark:border-zinc-700">
            <div></div>
            @foreach ($days as $date)
                @php $key = $date->toDateString(); @endphp
                <button type="button" wire:key="head-{{ $key }}" wire:click="showDay('{{ $key }}')" class="flex flex-col items-center gap-0.5 border-s border-zinc-200 py-2 transition hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-white/5" aria-label="{{ __('See :date', ['date' => $date->format('d/m')]) }}">
                    <span class="text-[11px] font-medium uppercase text-zinc-500">{{ $date->translatedFormat('D') }}</span>
                    <span @class([
                        'grid size-8 place-items-center rounded-full text-lg tabular-nums',
                        'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $key === $todayKey,
                    ])>{{ $date->day }}</span>
                </button>
            @endforeach
        </div>

        <div class="grid grid-cols-[3.5rem_repeat(7,minmax(0,1fr))] border-b border-zinc-200 dark:border-zinc-700">
            <div class="px-1.5 py-1.5 text-end text-[10px] leading-5 text-zinc-400">{{ __('All day') }}</div>
            @foreach ($days as $date)
                <div wire:key="allday-{{ $date->toDateString() }}" class="min-h-8 space-y-0.5 border-s border-zinc-200 p-1 dark:border-zinc-700">
                    @foreach ($this->eventsByDay->get($date->toDateString(), collect())->reject->isTimed() as $event)
                        <x-agenda.chip :event="$event" wire:key="{{ $event->key }}" />
                    @endforeach
                </div>
            @endforeach
        </div>

        <div
            class="max-h-[36rem] overflow-y-auto"
            x-data="{
                slot(event, day) {
                    const minutes = {{ $firstHour * 60 }} + Math.floor(event.offsetY / {{ $hourHeight / 2 }}) * 30;
                    $wire.create(day, null, String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0'));
                },
            }"
            x-init="$el.scrollTop = {{ max(0, $minutesToPixels(max(0, 7 - $firstHour) * 60) - 8) }}"
        >
            <div class="grid grid-cols-[3.5rem_repeat(7,minmax(0,1fr))] [--agenda-line:var(--color-zinc-200)] dark:[--agenda-line:var(--color-zinc-700)]" style="height: {{ ($lastHour - $firstHour) * $hourHeight }}px">
                <div class="relative" aria-hidden="true">
                    @foreach (range($firstHour + 1, $lastHour - 1) as $hour)
                        <span class="absolute end-2 -translate-y-1/2 text-[10px] tabular-nums text-zinc-400" style="top: {{ ($hour - $firstHour) * $hourHeight }}px">{{ sprintf('%02d:00', $hour) }}</span>
                    @endforeach
                </div>

                @foreach ($days as $date)
                    @php $key = $date->toDateString(); @endphp
                    <div
                        wire:key="column-{{ $key }}"
                        x-on:click.self="slot($event, '{{ $key }}')"
                        style="background-image: repeating-linear-gradient(to bottom, var(--agenda-line) 0 1px, transparent 1px {{ $hourHeight }}px)"
                        @class(['relative border-s border-zinc-200 dark:border-zinc-700', 'bg-zinc-50/60 dark:bg-white/[0.02]' => $key === $todayKey])
                        data-test="agenda-day-column"
                    >
                        @foreach ($this->lanes($this->eventsByDay->get($key, collect())->filter->isTimed()) as $placed)
                            @php
                                $event = $placed['event'];
                                $appointment = $event->appointment;
                                $canceled = $appointment->status === App\Enums\AppointmentStatus::Canceled;
                                $width = 100 / $placed['lanes'];
                                $height = max(20, $minutesToPixels((int) $event->startsAt->diffInMinutes($event->endsAt)));
                            @endphp
                            <button
                                type="button"
                                wire:key="{{ $event->key }}"
                                wire:click="open('{{ $appointment->ulid }}')"
                                style="top: {{ $minutesToPixels($event->startsAt->hour * 60 + $event->startsAt->minute - $firstHour * 60) }}px; height: {{ $height - 2 }}px; left: calc({{ $placed['lane'] * $width }}% + 2px); width: calc({{ $width }}% - 4px)"
                                @class([
                                    'absolute flex flex-col overflow-hidden rounded-md border-s-2 border-sky-500 bg-sky-50 px-1.5 py-0.5 text-start text-xs leading-4 text-sky-950 transition hover:bg-sky-100 dark:bg-sky-500/20 dark:text-sky-50 dark:hover:bg-sky-500/30',
                                    'opacity-50' => $canceled,
                                ])
                                data-test="appointment"
                            >
                                <span class="flex min-w-0 items-center gap-1 font-medium">
                                    <x-lab.status-badge :status="$appointment->status" class="size-2.5" />
                                    <span @class(['truncate', 'line-through' => $canceled])>{{ $event->title }}</span>
                                </span>
                                <span class="truncate tabular-nums opacity-70">{{ $event->startsAt->format('H:i') }}–{{ $event->endsAt->format('H:i') }}</span>
                                @if ($this->showsPersonals && ! $personalFilter && $appointment->personal)
                                    <span class="truncate opacity-70">{{ $appointment->personal->name }}</span>
                                @endif
                                <span class="sr-only">{{ $appointment->status->label() }}</span>
                            </button>
                        @endforeach

                        @if ($key === $todayKey && now()->hour >= $firstHour && now()->hour < $lastHour)
                            <div class="pointer-events-none absolute inset-x-0 z-10 flex items-center" style="top: {{ $minutesToPixels(now()->hour * 60 + now()->minute - $firstHour * 60) }}px" aria-hidden="true">
                                <span class="-ms-1 size-2 rounded-full bg-red-500"></span>
                                <span class="h-px flex-1 bg-red-500"></span>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
