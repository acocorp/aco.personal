@props(['model', 'consent', 'test'])

<form {{ $attributes->class('space-y-2') }}>
    <flux:textarea wire:model="{{ $model }}" rows="2" :aria-label="__('New note')" :placeholder="$consent ? __('A note for the next time, e.g., prefers machines, knee sore on Mondays') : __('A note for the next time, e.g., prefers machines, trains before work')" data-test="{{ $test }}-body" />
    @unless ($consent)
        <p class="text-xs text-ink-subtle">{{ __('No health consent on record yet: leave injuries and health conditions out of the notes for now.') }}</p>
    @endunless
    <div class="flex justify-end gap-2">
        <flux:button size="sm" variant="ghost" x-on:click="open = false">{{ __('Cancel') }}</flux:button>
        <flux:button size="sm" type="submit" data-test="{{ $test }}-save">{{ __('Save note') }}</flux:button>
    </div>
</form>
