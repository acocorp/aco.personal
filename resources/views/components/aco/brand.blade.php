{{-- The aço.personal lockup: the mark in a square and the name. compact: the mark only (the tablet rail). --}}
@props([
    'href' => null,
    'compact' => false,
])

@php($tag = $href ? 'a' : 'span')

<{{ $tag }}
    @if ($href) href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class('flex min-w-0 items-center gap-2.5 rounded-md focus-ring') }}
>
    <span class="grid size-7 shrink-0 place-items-center rounded-md bg-ink text-canvas">
        <x-aco.logo-mark class="size-4" />
    </span>
    <span @class(['truncate text-[15px] font-semibold tracking-tight text-ink', 'sr-only' => $compact])>{{ config('app.name', 'aço.personal') }}</span>
</{{ $tag }}>
