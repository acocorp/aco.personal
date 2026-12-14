@props(['label'])

<flux:dropdown align="start">
    <button type="button" aria-label="{{ $label }}" {{ $attributes->class('grid size-5 shrink-0 place-items-center rounded-full text-ink-subtle transition-colors duration-150 ease-fluid hover:text-ink focus-ring') }}>
        <flux:icon.information-circle variant="micro" class="size-4" />
    </button>

    <div popover="manual" class="w-[min(19rem,calc(100vw-2rem))] rounded-xl border border-line bg-overlay p-3 text-sm text-ink shadow-float">
        {{ $slot }}
    </div>
</flux:dropdown>
