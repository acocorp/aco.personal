@props([
    'planned' => [],
    'done' => [],
    'missed' => [],
])

@php
    $today = now()->dayOfWeekIso;
    $label = $planned === []
        ? __('No workouts planned')
        : __(':done of :total workouts this week', ['done' => count($done), 'total' => count($planned)]);
@endphp

<span role="img" aria-label="{{ $label }}" {{ $attributes->class('inline-flex gap-1') }}>
    @foreach (App\Enums\Weekday::cases() as $day)
        <span aria-hidden="true" @class([
            'grid size-5 place-items-center rounded-full text-[10px] leading-none font-bold',
            'bg-ink text-surface' => in_array($day->value, $done, true),
            'text-danger ring-[1.5px] ring-danger ring-inset' => ! in_array($day->value, $done, true) && in_array($day->value, $missed, true),
            'text-ink ring-[1.5px] ring-ink ring-inset' => ! in_array($day->value, $done, true) && ! in_array($day->value, $missed, true) && in_array($day->value, $planned, true) && $day->value === $today,
            'text-ink-muted ring-[1.5px] ring-line-strong ring-inset' => ! in_array($day->value, $done, true) && ! in_array($day->value, $missed, true) && in_array($day->value, $planned, true) && $day->value !== $today,
            'text-ink-subtle/60' => ! in_array($day->value, [...$done, ...$missed, ...$planned], true),
        ])>{{ mb_substr($day->short(), 0, 1) }}</span>
    @endforeach
</span>
