{{--
    One number that leads somewhere: a label, the value, a line of context.
    With href, the whole stat is a link to the list behind the number. tone colors
    the value when it asks for attention (warning, danger) or says all is well (success).
--}}
@props([
    'label',
    'value',
    'hint' => null,
    'href' => null,
    'tone' => null,
])

@php
    $tag = $href ? 'a' : 'div';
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
        'text-ink' => ! $tone,
        'text-warning' => $tone === 'warning',
        'text-danger' => $tone === 'danger',
        'text-success' => $tone === 'success',
    ])>{{ $value }}</div>
    @if ($hint)
        <div class="mt-0.5 truncate text-xs text-ink-subtle">{{ $hint }}</div>
    @endif
</{{ $tag }}>
