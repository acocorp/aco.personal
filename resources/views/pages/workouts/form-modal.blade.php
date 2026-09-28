{{--
    Name and day of a workout, shared by the phase and workout pages. The component
    provides $workoutName, $workoutDay (0 = any day), $formKey, $editingWorkoutId
    and saveWorkout().
--}}
<flux:modal name="workout-form" focusable class="w-full max-w-lg">
    <form wire:submit="saveWorkout" class="space-y-6">
        <flux:heading size="lg">{{ $editingWorkoutId ? __('Edit workout') : __('New workout') }}</flux:heading>

        <flux:input wire:model="workoutName" :label="__('Workout name')" :placeholder="__('e.g., Upper body, Legs and glutes, Full body')" maxlength="60" required data-test="workout-name" />

        <flux:field>
            <flux:label>{{ __('Day') }}</flux:label>
            <flux:description>{{ __('Plan it for a weekday, or leave it free for any day.') }}</flux:description>
            <x-lab.segmented-control
                wire:model="workoutDay"
                wire:key="workout-day-{{ $formKey }}"
                :label="__('Day')"
                :options="[0 => __('Free')] + collect(App\Enums\Weekday::cases())->mapWithKeys(fn ($day) => [$day->value => $day->short()])->all()"
            />
            <flux:error name="workoutDay" />
        </flux:field>

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button variant="primary" type="submit" data-test="workout-save">{{ $editingWorkoutId ? __('Save') : __('Add workout') }}</flux:button>
        </div>
    </form>
</flux:modal>
