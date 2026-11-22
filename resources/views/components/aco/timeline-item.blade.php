{{--
    One entry of a aco.timeline: when and by whom on top, what below.
    strong: the dot is solid (something written, like a note), otherwise hollow (a recorded event).
    icon: a circle with the entry's type instead of the dot (use with aco.timeline icons);
    then the entry reads what first, with when and by whom below it.
--}}
@props([
    'when' => null,
    'strong' => false,
    'icon' => null,
])

<li {{ $attributes->class(['relative flex gap-3', 'ps-6' => ! $icon]) }}>
    @if ($icon)
        <span aria-hidden="true" @class([
            'grid size-7 shrink-0 place-items-center rounded-full ring-1',
            'bg-surface-2 text-ink ring-line-strong' => $strong,
            'bg-surface text-ink-subtle ring-line' => ! $strong,
        ])>
            <flux:icon :icon="$icon" variant="micro" class="size-3.5" />
        </span>
    @else
        <span aria-hidden="true" @class([
            'absolute inset-s-0 top-1.5 size-2.5 rounded-full ring-4 ring-canvas',
            'bg-ink' => $strong,
            'border border-line-strong bg-canvas' => ! $strong,
        ])></span>
    @endif

    <div @class(['min-w-0 flex-1', 'pt-1' => $icon])>
        @if ($when && ! $icon)
            <div class="text-xs text-ink-subtle">{{ $when }}</div>
        @endif
        <div @class(['text-sm whitespace-pre-line', 'mt-0.5' => ! $icon, 'text-ink' => $strong, 'text-ink-muted' => ! $strong])>{{ $slot }}</div>
        @if ($when && $icon)
            <div class="mt-0.5 text-xs tabular-nums text-ink-subtle">{{ $when }}</div>
        @endif
    </div>

    @isset($actions)
        <div class="shrink-0">{{ $actions }}</div>
    @endisset
</li>
