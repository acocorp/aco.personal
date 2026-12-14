@props([
    'item',
    'block',
    'index',
    'editable' => false,
    'linkable' => false,
    'avoid' => false,
])

@php
    $name = $item->exercise()->name;
@endphp

<x-workout.step
    :place="$block->place($index)"
    :summary="$block->summary()"
    :row="'gap-2 px-2 py-3 sm:gap-3 sm:px-3'.($avoid ? ' shadow-[inset_2px_0_0_var(--color-red-500)]' : '')"
    wire:key="item-{{ $item->id }}"
    wire:sort:item="{{ $item->id }}"
    data-reorder-id="{{ $item->id }}"
    data-reorder-label="{{ $name }}"
    ::class="grabbed === '{{ $item->id }}' && 'z-20 scale-[1.01] shadow-float'"
    class="group/item transition-[scale,box-shadow] duration-200 ease-fluid"
    data-test="workout-item"
>
    <div class="flex flex-col items-center gap-1 pt-0.5">
        @if ($editable)
            <x-aco.reorder-handle :label="$name" />
        @endif
        <span @class(['text-2xs tabular-nums', 'font-bold text-ink' => $block->superset(), 'font-medium text-ink-subtle' => ! $block->superset()])>{{ $block->label($index) }}</span>
    </div>

    {{ $slot }}

    @if ($editable)
        <x-aco.icon-button icon="x-mark" :label="__('Remove :name', ['name' => $name])" wire:click="removeItem({{ $item->id }})" class="shrink-0" />
    @endif

    <x-slot:after>
        @if ($editable && $linkable)
            <x-workout.link :item="$item->id" :name="$name" :linked="$item->linked" />
        @endif
    </x-slot:after>
</x-workout.step>
