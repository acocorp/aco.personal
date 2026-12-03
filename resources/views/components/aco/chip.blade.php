@props([
    'remove' => null,
    'label' => null,
])

<span {{ $attributes->class([
    'inline-flex h-7 max-w-full items-center gap-1 rounded-md bg-selected text-[13px] text-ink',
    'ps-2.5 pe-1' => $remove,
    'px-2.5' => ! $remove,
]) }}>
    <span class="truncate">{{ $slot }}</span>

    @if ($remove)
        <button
            type="button"
            wire:click="{{ $remove }}"
            aria-label="{{ __('Remove :name', ['name' => $label ?? trim(strip_tags($slot))]) }}"
            class="grid size-5 shrink-0 place-items-center rounded text-ink-subtle transition-colors hover:bg-hover hover:text-ink focus-ring"
        >
            <flux:icon.x-mark variant="micro" class="size-3.5" />
        </button>
    @endif
</span>
