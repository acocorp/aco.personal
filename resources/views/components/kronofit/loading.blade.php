{{--
    Shown while a Livewire request runs: target names the actions or properties
    it waits for (wire:target). Inline, next to what is loading.
--}}
@props(['target' => null])

<span
    wire:loading.flex
    @if ($target) wire:target="{{ $target }}" @endif
    role="status"
    {{ $attributes->class('items-center gap-1.5 text-xs text-ink-subtle') }}
>
    <flux:icon.loading variant="micro" class="size-3.5" />
    <span>{{ $slot->isNotEmpty() ? $slot : __('Loading…') }}</span>
</span>
