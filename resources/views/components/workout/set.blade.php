@props([
    'number',
    'kg',
    'reps',
    'unit',
    'state' => 'pending',
    'undo' => null,
])

@php
    $field = 'flex h-11 min-w-0 items-center gap-1 rounded-lg border px-2.5 transition-colors duration-150 ease-fluid focus-within:border-ink';
@endphp

<div {{ $attributes->class([
    'grid grid-cols-[2.25rem_minmax(0,1fr)_minmax(0,1fr)_2.5rem] items-center gap-2 rounded-xl p-1.5 transition-shadow duration-150 ease-fluid',
    'bg-surface ring-1 ring-line ring-inset' => $state === 'done',
    'bg-surface shadow-raised ring-2 ring-ink' => $state === 'current',
    'ring-1 ring-line ring-inset' => $state === 'pending',
]) }} data-test="training-set">
    <span @class([
        'grid size-9 place-items-center rounded-full headline text-lg leading-none',
        'bg-ink text-surface' => $state === 'done',
        'text-ink ring-2 ring-ink ring-inset' => $state === 'current',
        'text-ink-subtle' => $state === 'pending',
    ])>
        @if ($state === 'done')
            <flux:icon.check variant="micro" class="size-4" />
            <span class="sr-only">{{ __('Set :number done', ['number' => $number]) }}</span>
        @else
            {{ $number }}
        @endif
    </span>

    <label @class([$field, 'border-transparent' => $state === 'done', 'border-line-strong bg-surface' => $state === 'current', 'border-dashed border-line-strong' => $state === 'pending'])>
        <input type="text" inputmode="decimal" maxlength="10" wire:model="{{ $kg }}" placeholder="—" aria-label="{{ __('Load of set :number', ['number' => $number]) }}" @class(['headline w-full min-w-0 bg-transparent text-2xl leading-none outline-none placeholder:text-ink-subtle', 'text-ink' => $state !== 'pending', 'text-ink-subtle' => $state === 'pending']) />
        <span class="text-xs text-ink-subtle">kg</span>
    </label>

    <label @class([$field, 'border-transparent' => $state === 'done', 'border-line-strong bg-surface' => $state === 'current', 'border-dashed border-line-strong' => $state === 'pending'])>
        <input type="text" inputmode="numeric" maxlength="4" wire:model="{{ $reps }}" placeholder="—" aria-label="{{ __(':unit of set :number', ['unit' => $unit, 'number' => $number]) }}" @class(['headline w-full min-w-0 bg-transparent text-2xl leading-none outline-none placeholder:text-ink-subtle', 'text-ink' => $state !== 'pending', 'text-ink-subtle' => $state === 'pending']) />
        <span class="text-xs text-ink-subtle">{{ $unit }}</span>
    </label>

    @if ($undo)
        <x-aco.icon-button icon="arrow-uturn-left" :label="__('Take set :number back', ['number' => $number])" wire:click="{{ $undo }}" data-test="training-set-undo" />
    @else
        <span></span>
    @endif
</div>
