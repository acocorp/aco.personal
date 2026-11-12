{{--
    What a list or a page shows when there is nothing yet, or nothing matches:
    what happened, what to do, and the action to do it (actions slot).
    plain: no dashed border, for empty states inside a panel or a drawer.
--}}
@props([
    'icon' => null,
    'title',
    'description' => null,
    'plain' => false,
])

<div {{ $attributes->class([
    'flex flex-col items-center justify-center text-center',
    'rounded-lg border border-dashed border-line-strong px-6 py-10' => ! $plain,
    'px-4 py-8' => $plain,
]) }}>
    @if ($icon)
        <div class="mb-3 grid size-9 place-items-center rounded-lg bg-surface-2 text-ink-subtle ring-1 ring-line">
            <flux:icon :icon="$icon" variant="mini" />
        </div>
    @endif

    <p class="text-sm font-medium text-ink">{{ $title }}</p>

    @if ($description)
        <p class="mt-1 max-w-sm text-sm text-ink-muted">{{ $description }}</p>
    @endif

    @isset($actions)
        <div class="mt-4 flex flex-wrap justify-center gap-2">{{ $actions }}</div>
    @endisset
</div>
