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
        'block min-w-0 px-5 py-4',
        'transition-colors duration-150 ease-fluid hover:bg-hover focus-ring' => $href,
    ]) }}
>
    <div class="eyebrow truncate">{{ $label }}</div>
    <div @class([
        'mt-2 headline text-[2.75rem] leading-none',
        $tone?->text() ?? 'text-ink',
    ])>{{ $value }}</div>
    @if ($hint)
        <div class="mt-1.5 truncate text-[13px] text-ink-subtle">{{ $hint }}</div>
    @endif
    {{ $slot }}
</{{ $tag }}>
