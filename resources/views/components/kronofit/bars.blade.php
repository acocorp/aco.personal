{{--
    Counts over consecutive periods (workouts per week) as one series of bars.
    bars: list of [label, value]; the tooltip shows each one, the label summarizes
    them all for screen readers. Empty periods keep a low stub, so gaps read as gaps.
    Size it with a height class.
--}}
@props([
    'bars' => [],
    'label',
    'from' => null,
    'to' => null,
])

@php
    $peak = max(1, ...array_map(fn (array $bar) => (int) $bar[1], $bars ?: [[null, 0]]));
@endphp

<div {{ $attributes->class('flex flex-col gap-1.5') }}>
    <div class="flex min-h-0 flex-1 items-end gap-0.5" role="img" aria-label="{{ $label }}">
        @foreach ($bars as [$period, $value])
            <flux:tooltip :content="$period.': '.$value" class="flex h-full flex-1 flex-col items-center justify-end">
                <div
                    @class(['w-full max-w-7 rounded-t-sm transition-colors', 'bg-ink/75 hover:bg-ink' => $value > 0, 'bg-selected' => $value <= 0])
                    style="height: {{ $value > 0 ? max(10, $value / $peak * 100) : 5 }}%"
                ></div>
            </flux:tooltip>
        @endforeach
    </div>

    @if ($from || $to)
        <div class="flex justify-between text-2xs text-ink-subtle">
            <span>{{ $from }}</span>
            <span>{{ $to }}</span>
        </div>
    @endif
</div>
