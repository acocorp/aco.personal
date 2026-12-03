@props([
    'label',
    'value',
    'hint' => null,
    'href' => null,
    'tone' => null,
])

@php
    $tag = $href ? 'a' : 'div';
    $tone = App\Enums\Tone::of($tone);
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class([
        'block min-w-0 px-4 py-3',
        'transition-colors duration-150 ease-fluid hover:bg-hover focus-ring' => $href,
    ]) }}
>
    <div class="eyebrow truncate">{{ $label }}</div>
    <div @class([
        'mt-1 text-2xl leading-8 font-semibold tracking-tight tabular-nums',
        $tone?->text() ?? 'text-ink',
    ])>{{ $value }}</div>
    @if ($hint)
        <div class="mt-0.5 truncate text-xs text-ink-subtle">{{ $hint }}</div>
    @endif
</{{ $tag }}>
