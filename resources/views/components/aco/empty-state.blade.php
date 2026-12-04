@props([
    'icon' => null,
    'title',
    'description' => null,
    'plain' => false,
])

<div {{ $attributes->class([
    'flex flex-col items-center justify-center text-center',
    'rounded-2xl border border-dashed border-line-strong px-6 py-10' => ! $plain,
    'px-4 py-8' => $plain,
]) }}>
    @if ($icon)
        <div class="mb-3 grid size-10 place-items-center rounded-full bg-surface-2 text-ink-subtle">
            <flux:icon :icon="$icon" variant="mini" />
        </div>
    @endif

    <p class="text-sm font-semibold text-ink">{{ $title }}</p>

    @if ($description)
        <p class="mt-1 max-w-sm text-sm text-ink-muted">{{ $description }}</p>
    @endif

    @isset($actions)
        <div class="mt-4 flex flex-wrap justify-center gap-2">{{ $actions }}</div>
    @endisset
</div>
