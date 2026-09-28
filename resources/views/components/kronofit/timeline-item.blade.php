{{--
    One entry of a kronofit.timeline: when and by whom on top, what below.
    strong: the dot is solid (something written, like a note), otherwise hollow (a recorded event).
--}}
@props([
    'when' => null,
    'strong' => false,
])

<li {{ $attributes->class('relative flex gap-3 ps-6') }}>
    <span aria-hidden="true" @class([
        'absolute inset-s-0 top-1.5 size-2.5 rounded-full ring-4 ring-canvas',
        'bg-ink' => $strong,
        'border border-line-strong bg-canvas' => ! $strong,
    ])></span>

    <div class="min-w-0 flex-1">
        @if ($when)
            <div class="text-xs text-ink-subtle">{{ $when }}</div>
        @endif
        <div @class(['mt-0.5 text-sm whitespace-pre-line', 'text-ink' => $strong, 'text-ink-muted' => ! $strong])>{{ $slot }}</div>
    </div>

    @isset($actions)
        <div class="shrink-0">{{ $actions }}</div>
    @endisset
</li>
