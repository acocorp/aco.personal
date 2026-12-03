<?php

namespace App\Livewire\Concerns;

use App\Actions\Programs\SummarizeActivation;
use App\Data\WorkoutActivation;
use App\Models\WorkoutItem;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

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

    protected function forgetItems(): void
    {
        unset($this->items, $this->inWorkout, $this->activation);
    }
}
