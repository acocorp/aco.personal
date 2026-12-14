<?php

namespace App\Livewire\Concerns;

use App\Enums\Weekday;
use App\Models\Workout;
use Flux\Flux;

trait ManagesWorkoutForm
{
    public ?int $editingWorkoutId = null;

    public string $workoutName = '';

    /** @var list<int|string> */
    public array $workoutDays = [];

    public int $formKey = 0;

    protected function openWorkoutForm(?Workout $workout = null): void
    {
        $this->editingWorkoutId = $workout?->id;
        $this->workoutName = (string) $workout?->name;
        $this->workoutDays = $workout?->weekdays->map(fn (Weekday $day) => $day->value)->all() ?? [];
        $this->formKey++;
        $this->resetValidation();

        Flux::modal('workout-form')->show();
    }

    /**
     * @return array{name: string, weekdays: list<Weekday>}
     */
    protected function validatedWorkout(): array
    {
        $this->validate([
            'workoutName' => ['required', 'string', 'max:60'],
            'workoutDays' => ['array', 'max:7'],
            'workoutDays.*' => ['integer', 'distinct', 'between:1,7'],
        ]);

        return [
            'name' => trim($this->workoutName),
            'weekdays' => collect($this->workoutDays)->map(fn (int|string $day) => Weekday::from((int) $day))->sortBy('value')->values()->all(),
        ];
    }
}
