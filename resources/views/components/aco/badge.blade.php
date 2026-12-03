@props([
    'tone' => 'neutral',
    'icon' => null,
    'size' => 'sm',
])

@php($tone = App\Enums\Tone::of($tone) ?? App\Enums\Tone::Neutral)

<span {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-1 rounded-md font-medium whitespace-nowrap',
    'h-5 px-1.5 text-2xs' => $size === 'sm',
    'h-6 px-2 text-xs' => $size === 'md',
    $tone->badge(),
]) }}>
    @if ($icon)
        <flux:icon :icon="$icon" variant="micro" class="-ms-0.5 size-3" />
    @endif
    {{ $slot }}
</span>
