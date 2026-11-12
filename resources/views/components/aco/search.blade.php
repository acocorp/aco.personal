{{--
    The search field of a list. Bind with wire:model.live.debounce. shortcut: "/"
    focuses it from anywhere on the page (except while typing in another field).
--}}
@props([
    'placeholder' => null,
    'shortcut' => false,
    'size' => null,
])

<div
    @if ($shortcut)
        x-data
        x-on:keydown.slash.window="if (! $event.target.closest('input, textarea, select, [contenteditable]')) { $event.preventDefault(); $el.querySelector('input')?.focus() }"
    @endif
    {{ $attributes->only('class')->class('min-w-0') }}
>
    <flux:input
        type="search"
        icon="magnifying-glass"
        clearable
        :size="$size"
        :kbd="$shortcut ? '/' : null"
        :placeholder="$placeholder ?? __('Search')"
        autocomplete="off"
        {{ $attributes->except('class') }}
    />
</div>
