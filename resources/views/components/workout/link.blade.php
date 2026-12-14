@props([
    'item',
    'name',
    'linked' => false,
    'offset' => 'start-5 sm:start-6',
])

@if ($linked)
    <button
        type="button"
        wire:click="linkItem({{ $item }}, false)"
        aria-label="{{ __('Unlink :name from the next exercise', ['name' => $name]) }}"
        class="absolute {{ $offset }} bottom-0 z-10 grid size-6 translate-y-1/2 place-items-center rounded-full bg-ink text-surface transition-colors hover:bg-ink/80 focus-ring"
        data-test="workout-item-unlink"
    >
        <flux:icon.link variant="micro" class="size-3.5" />
    </button>
@else
    <button
        type="button"
        wire:click="linkItem({{ $item }}, true)"
        aria-label="{{ __('Link :name with the next exercise', ['name' => $name]) }}"
        class="absolute start-1/2 bottom-0 z-10 inline-flex h-6 -translate-x-1/2 translate-y-1/2 items-center gap-1 rounded-full border border-line-strong bg-surface px-2.5 text-xs font-medium text-ink-muted shadow-raised transition-[opacity,color] duration-150 ease-fluid hover:text-ink focus-ring [@media(hover:hover)]:opacity-0 group-hover/item:opacity-100 focus-visible:opacity-100"
        data-test="workout-item-link"
    >
        <flux:icon.link variant="micro" class="size-3.5" />
        {{ __('Link') }}
    </button>
@endif
