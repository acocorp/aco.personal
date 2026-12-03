@props([
    'label' => null,
    'description' => __('Tick as many as apply.'),
    'size' => 'sm',
])

<flux:field>
    @if ($label)
        <flux:label>{{ $label }}</flux:label>
        <flux:description>{{ $description }}</flux:description>
    @endif

    <div role="group" aria-label="{{ $label ?? __('Goals') }}" @class(['grid grid-cols-2 gap-2 sm:grid-cols-3' => $size === 'lg', 'flex flex-wrap gap-1.5' => $size !== 'lg']) data-test="goal-picker">
        @foreach (App\Enums\StudentGoal::cases() as $goal)
            <x-aco.filter-chip as="checkbox" choice :size="$size" :icon="$size === 'lg' ? $goal->icon() : null" wire:model.live="form.goals" value="{{ $goal->value }}" wire:key="goal-{{ $goal->value }}" data-test="goal-{{ $goal->value }}">{{ $goal->label() }}</x-aco.filter-chip>
        @endforeach
    </div>

    <flux:error name="form.goals" />
</flux:field>
