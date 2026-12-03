@props([
    'label',
    'handler',
])

@php($instructions = 'reorder-help-'.Str::random(8))

<div
    x-data="acoReorderList({
        handler: @js($handler),
        messages: @js([
            'picked' => __('Picked up :name, position :position of :total.'),
            'moved' => __('Moved :name to position :position of :total.'),
            'dropped' => __('Dropped :name at position :position of :total.'),
            'cancelled' => __('Cancelled. :name returned to position :position of :total.'),
        ]),
    })"
    {{ $attributes->class('w-full') }}
>
    <ul x-ref="list" wire:sort="{{ $handler }}" aria-label="{{ $label }}" aria-describedby="{{ $instructions }}" class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface">
        {{ $slot }}
    </ul>

    <p id="{{ $instructions }}" class="sr-only">
        {{ __('Press Space to pick up. While holding, use the arrow keys to move, Space to drop, or Escape to cancel.') }}
    </p>
    <p class="sr-only" aria-live="assertive" aria-atomic="true" x-text="announcement"></p>
</div>
