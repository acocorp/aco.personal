@props(['weekdays', 'size' => 'md'])

<span {{ $attributes->class([
    'grid shrink-0 place-items-center rounded-md font-semibold tracking-wide uppercase',
    'size-10 text-[11px]' => $size === 'md',
    'size-8 text-[10px]' => $size === 'sm',
    'bg-ink text-canvas' => $weekdays->isNotEmpty(),
    'bg-selected text-ink-subtle' => $weekdays->isEmpty(),
]) }} @if ($weekdays->count() > 1) title="{{ $weekdays->map(fn ($day) => $day->short())->join(' · ') }}" @endif>{{ match ($weekdays->count()) {
    0 => __('Free'),
    1 => $weekdays->first()->short(),
    default => $weekdays->count().'×',
} }}</span>
