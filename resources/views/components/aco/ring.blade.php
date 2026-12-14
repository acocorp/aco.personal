@props([
    'value' => 0,
    'label',
    'tone' => 'success',
    'stroke' => 3,
    'live' => null,
])

@php
    $value = max(0, min(100, (int) round($value)));
    $tone = App\Enums\Tone::of($tone) ?? App\Enums\Tone::Success;
@endphp

<span {{ $attributes->class('relative grid shrink-0 place-items-center') }}>
    <svg viewBox="0 0 40 40" role="img" aria-label="{{ $label }}" class="absolute inset-0 size-full -rotate-90">
        <circle cx="20" cy="20" r="{{ 20 - $stroke / 2 - 0.5 }}" fill="none" stroke-width="{{ $stroke }}" class="stroke-selected" />
        @if ($live)
            <circle cx="20" cy="20" r="{{ 20 - $stroke / 2 - 0.5 }}" fill="none" stroke-width="{{ $stroke }}" stroke-linecap="round" pathLength="100" x-bind:stroke-dasharray="({{ $live }}) + ' 100'" class="{{ $tone->stroke() }}" />
        @elseif ($value > 0)
            <circle cx="20" cy="20" r="{{ 20 - $stroke / 2 - 0.5 }}" fill="none" stroke-width="{{ $stroke }}" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ $value }} 100" @class(['transition-[stroke-dasharray] duration-500 ease-fluid', $tone->stroke()]) />
        @endif
    </svg>
    {{ $slot }}
</span>
