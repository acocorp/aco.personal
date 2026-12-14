@props([
    'icon',
    'label',
    'description' => null,
    'danger' => false,
])

<button type="button" {{ $attributes->class([
    'flex w-full items-center gap-3.5 rounded-xl px-1 py-3.5 text-start transition-colors duration-150 ease-fluid hover:bg-hover focus-ring',
    'text-danger' => $danger,
    'text-ink' => ! $danger,
]) }}>
    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-selected">
        <flux:icon :icon="$icon" variant="mini" class="size-5" />
    </span>
    <span class="min-w-0">
        <span class="block text-[15px] font-medium">{{ $label }}</span>
        @if ($description)
            <span class="block text-[12.5px] text-ink-subtle">{{ $description }}</span>
        @endif
    </span>
</button>
