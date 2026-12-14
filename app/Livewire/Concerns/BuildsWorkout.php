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
     * @return list<array{id: int, key: string, name: string}>
     */
    #[Computed]
    public function lineup(): array
    {
        return $this->items
            ->map(fn (WorkoutItem $item) => ['id' => $item->id, 'key' => $item->exercise_key, 'name' => $item->exercise()->name])
            ->values()
            ->all();
    }

    #[Computed]
    public function activation(): WorkoutActivation
    {
        return app(SummarizeActivation::class)->handle($this->items->map(fn (WorkoutItem $item) => $item->exercise()));
    }

    protected function forgetItems(): void
    {
        unset($this->items, $this->lineup, $this->activation);
    }
}
