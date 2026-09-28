{{--
    Based on xevrion/ui-lab (status-picker), MIT © 2026 Yash Bavadiya.
    Each status has its own shape, not just its own colour, so it reads at a
    glance and for colour-blind eyes too. Decorative: pair it with the label.
--}}
@props(['status'])

@php($value = $status instanceof BackedEnum ? $status->value : $status)

<svg viewBox="0 0 12 12" aria-hidden="true" {{ $attributes->class('size-3 shrink-0') }}>
    @switch($value)
        @case('done')
            <circle cx="6" cy="6" r="5" fill="oklch(0.72 0.17 135)" />
            <path d="M3.6 6.2 5.2 7.8 8.4 4.5" fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
            @break
        @case('partial')
            <circle cx="6" cy="6" r="4.2" fill="none" stroke="oklch(0.75 0.15 75)" stroke-width="1.6" />
            <path d="M6 1.8a4.2 4.2 0 0 1 0 8.4Z" fill="oklch(0.75 0.15 75)" />
            @break
        @case('missed')
        @case('skipped')
            <circle cx="6" cy="6" r="5" fill="oklch(0.62 0.2 25)" />
            <rect x="3" y="5.1" width="6" height="1.8" rx="0.9" fill="#fff" />
            @break
        @case('canceled')
            <circle cx="6" cy="6" r="3.9" fill="none" stroke="oklch(0.65 0 0)" stroke-width="2.2" />
            <path d="M3.2 8.8 8.8 3.2" stroke="oklch(0.65 0 0)" stroke-width="1.6" stroke-linecap="round" />
            @break
        @default
            <circle cx="6" cy="6" r="3.9" fill="none" stroke="oklch(0.65 0.13 240)" stroke-width="2.2" />
    @endswitch
</svg>
