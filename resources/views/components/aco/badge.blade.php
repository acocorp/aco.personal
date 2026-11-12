{{--
    A short label with a tone. Tones mean the same everywhere:
    success = active, done, on track · warning = needs attention soon · danger = avoid, missed, overdue
    info = scheduled, upcoming · accent = new · neutral = everything else · solid = counts on dark chips.
--}}
@props([
    'tone' => 'neutral',
    'icon' => null,
    'size' => 'sm',
])

<span {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-1 rounded-md font-medium whitespace-nowrap',
    'h-5 px-1.5 text-2xs' => $size === 'sm',
    'h-6 px-2 text-xs' => $size === 'md',
    match ($tone) {
        'success' => 'bg-lime-500/15 text-success',
        'warning' => 'bg-amber-500/15 text-warning',
        'danger' => 'bg-red-500/12 text-danger',
        'info' => 'bg-sky-500/12 text-info',
        'accent' => 'bg-violet-500/14 text-ink',
        'solid' => 'bg-ink text-canvas',
        default => 'bg-ink/7 text-ink-muted',
    },
]) }}>
    @if ($icon)
        <flux:icon :icon="$icon" variant="micro" class="-ms-0.5 size-3" />
    @endif
    {{ $slot }}
</span>
