@props([
    'href' => null,
    'compact' => false,
])

@php($tag = $href ? 'a' : 'span')
@php([$name, $suffix] = array_pad(explode('.', config('app.name', 'aço.personal'), 2), 2, null))

<{{ $tag }}
    @if ($href) href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class('flex min-w-0 shrink-0 items-center gap-2.5 rounded-lg focus-ring') }}
>
    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-ink text-surface">
        <x-aco.logo-mark class="size-4.5" />
    </span>
    <span @class(['truncate font-display text-2xl leading-none font-bold tracking-[0.01em] text-ink', 'sr-only' => $compact])>{{ $name }}@if ($suffix)<span class="font-medium text-ink-subtle">.{{ $suffix }}</span>@endif</span>
</{{ $tag }}>
