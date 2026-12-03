<?php

namespace App\Livewire\Concerns;

use App\Enums\Weekday;
use App\Models\Workout;
use Flux\Flux;

trait ManagesWorkoutForm
{
    public ?int $editingWorkoutId = null;

    public string $workoutName = '';

    public int $workoutDay = 0;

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
