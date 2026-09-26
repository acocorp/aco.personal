<?php

namespace App\Livewire\Concerns;

use App\Enums\Weekday;
use App\Models\Workout;
use Flux\Flux;

/**
 * State of the workout name-and-day modal (pages/workouts/form-modal), shared by
 * the phase page, which adds and edits workouts, and the workout page.
 */
trait ManagesWorkoutForm
{
    public ?int $editingWorkoutId = null;

    public string $workoutName = '';

    /** ISO weekday, or 0 for any day. */
    public int $workoutDay = 0;

    /** Bumped on each open so the day picker starts from the current value. */
    public int $formKey = 0;

    protected function openWorkoutForm(?Workout $workout = null): void
    {
        $this->editingWorkoutId = $workout?->id;
        $this->workoutName = (string) $workout?->name;
        $this->workoutDay = $workout?->weekday?->value ?? 0;
        $this->formKey++;
        $this->resetValidation();

        Flux::modal('workout-form')->show();
    }

    /**
     * @return array{name: string, weekday: Weekday|null}
     */
    protected function validatedWorkout(): array
    {
        $this->validate([
            'workoutName' => ['required', 'string', 'max:60'],
            'workoutDay' => ['required', 'integer', 'between:0,7'],
        ]);

        return ['name' => trim($this->workoutName), 'weekday' => Weekday::tryFrom($this->workoutDay)];
    }
}
