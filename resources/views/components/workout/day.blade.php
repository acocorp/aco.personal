{{-- The weekday a workout is planned for, as a small tile; "Free" when it is for any day. --}}
@props(['weekday' => null, 'size' => 'md'])

<span {{ $attributes->class([
    'grid shrink-0 place-items-center rounded-md font-semibold tracking-wide uppercase',
    'size-10 text-[11px]' => $size === 'md',
    'size-8 text-[10px]' => $size === 'sm',
    'bg-ink text-canvas' => $weekday,
    'bg-selected text-ink-subtle' => ! $weekday,
]) }}>{{ $weekday?->short() ?? __('Free') }}</span>
