<?php

namespace App\Livewire\Concerns;

use App\Actions\Programs\SummarizeActivation;
use App\Data\WorkoutActivation;
use App\Models\WorkoutItem;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * What a workout builder page shows about its workout ($this->workout): the
 * exercises, how many times each one is in it (for the exercise picker), and the
 * areas they train. Shared by a student's workout and a template's workout.
 */
trait BuildsWorkout
{
    /**
     * @return Collection<int, WorkoutItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->workout->items()->get();
    }

    /**
     * How many times each exercise is already in this workout, by key.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function inWorkout(): array
    {
        return $this->items->countBy('exercise_key')->all();
    }

    #[Computed]
    public function activation(): WorkoutActivation
    {
        return app(SummarizeActivation::class)->handle($this->items->map(fn (WorkoutItem $item) => $item->exercise()));
    }

    /**
     * After the exercises change: recompute everything above on the next render.
     */
    protected function forgetItems(): void
    {
        unset($this->items, $this->inWorkout, $this->activation);
    }
}
