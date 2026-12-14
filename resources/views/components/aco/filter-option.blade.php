@props(['label', 'count' => null])

<div class="flex min-h-8 items-center justify-between gap-3">
    <flux:checkbox :label="$label" :attributes="$attributes" />
    @if ($count)
        <span class="text-sm font-semibold tabular-nums text-warning">{{ $count }}</span>
    @endif
</div>
