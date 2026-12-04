<x-aco.dialog name="workout-form" :title="$editingWorkoutId ? __('Edit workout') : __('New workout')" focusable>
    <form wire:submit="saveWorkout" class="space-y-5">
        <flux:input wire:model="workoutName" :label="__('Workout name')" :placeholder="__('e.g., Upper body, Legs and glutes, Full body')" maxlength="60" required data-test="workout-name" />

        <flux:field>
            <flux:label>{{ __('Days') }}</flux:label>
            <flux:description>{{ __('Pick one or more weekdays, or none for any day.') }}</flux:description>
            <div role="group" aria-label="{{ __('Days') }}" class="flex flex-wrap gap-1.5" wire:key="workout-days-{{ $formKey }}">
                @foreach (App\Enums\Weekday::cases() as $day)
                    <x-aco.filter-chip as="checkbox" choice wire:model="workoutDays" value="{{ $day->value }}" wire:key="workout-day-{{ $day->value }}" data-test="workout-day-{{ $day->value }}">{{ $day->short() }}</x-aco.filter-chip>
                @endforeach
            </div>
            <flux:error name="workoutDays" />
        </flux:field>

        <x-aco.form-actions>
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button variant="primary" type="submit" data-test="workout-save">{{ $editingWorkoutId ? __('Save') : __('Add workout') }}</flux:button>
        </x-aco.form-actions>
    </form>
</x-aco.dialog>
