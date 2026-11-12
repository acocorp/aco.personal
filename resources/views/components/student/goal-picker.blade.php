{{--
    The goals a student usually comes for (App\Enums\StudentGoal), as chips to tick,
    several at once, bound to the component's goals (live, so ticking Other can ask
    for the free-text goal). Used by the personal's forms and, size="lg", in a grid of
    big chips to tap, by the student's sign-up.
--}}
@props([
    'label' => __('Goals'),
    'description' => __('Tick as many as apply.'),
    'size' => 'sm',
])

<flux:field>
    <flux:label>{{ $label }}</flux:label>
    <flux:description>{{ $description }}</flux:description>

    <div role="group" aria-label="{{ $label }}" @class(['grid grid-cols-2 gap-2 sm:grid-cols-3' => $size === 'lg', 'flex flex-wrap gap-1.5' => $size !== 'lg']) data-test="goal-picker">
        @foreach (App\Enums\StudentGoal::cases() as $goal)
            <x-aco.filter-chip as="checkbox" choice :size="$size" wire:model.live="goals" value="{{ $goal->value }}" wire:key="goal-{{ $goal->value }}" data-test="goal-{{ $goal->value }}">{{ $goal->label() }}</x-aco.filter-chip>
        @endforeach
    </div>

    <flux:error name="goals" />
</flux:field>
