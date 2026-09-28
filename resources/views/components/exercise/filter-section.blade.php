{{-- A titled block of the exercise filters panel; $clear names the filter its "Clear" button empties. --}}
@props(['title', 'clear' => null, 'note' => null])

<fieldset {{ $attributes->class('space-y-3 border-t border-line pt-4 first:border-t-0 first:pt-0') }}>
    <div class="flex items-center justify-between gap-2">
        <legend class="eyebrow">{{ $title }}</legend>
        @if ($clear)
            <flux:button size="xs" variant="subtle" wire:click="clearFilters('{{ $clear }}')">{{ __('Clear') }}</flux:button>
        @endif
    </div>

    {{ $slot }}

    @if ($note)
        <p class="text-xs text-ink-subtle">{{ $note }}</p>
    @endif
</fieldset>
