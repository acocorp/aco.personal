{{--
    Something the personal should know before going on: a warning, a problem,
    a note. tone: info, warning, danger, success or neutral. Actions go on the right.
--}}
@props([
    'tone' => 'info',
    'title' => null,
    'icon' => null,
])

@php
    $icon ??= match ($tone) {
        'warning', 'danger' => 'exclamation-triangle',
        'success' => 'check-circle',
        default => 'information-circle',
    };
@endphp

<div role="{{ in_array($tone, ['warning', 'danger'], true) ? 'alert' : 'status' }}" {{ $attributes->class([
    'flex gap-3 rounded-lg border px-4 py-3 text-sm',
    match ($tone) {
        'warning' => 'border-amber-500/25 bg-amber-500/7',
        'danger' => 'border-red-500/25 bg-red-500/7',
        'success' => 'border-lime-500/25 bg-lime-500/7',
        'neutral' => 'border-line bg-surface-2',
        default => 'border-sky-500/25 bg-sky-500/6',
    },
]) }}>
    <flux:icon :icon="$icon" variant="mini" :class="'mt-px size-4 shrink-0 '.match ($tone) {
        'warning' => 'text-warning',
        'danger' => 'text-danger',
        'success' => 'text-success',
        'neutral' => 'text-ink-subtle',
        default => 'text-info',
    }" />

    <div class="min-w-0 flex-1 space-y-1">
        @if ($title)
            <p class="font-medium text-ink">{{ $title }}</p>
        @endif
        @if ($slot->isNotEmpty())
            <div class="text-ink-muted">{{ $slot }}</div>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-start gap-2">{{ $actions }}</div>
    @endisset
</div>
