<?php

namespace App\Livewire\Concerns;

use App\Actions\Programs\LinkWorkoutItem;
use App\Actions\Programs\MoveWorkoutItem;
use App\Actions\Programs\RemoveWorkoutItem;
use App\Actions\Programs\SummarizeActivation;
use App\Data\Block;
use App\Data\WorkoutActivation;
use App\Models\WorkoutItem;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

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
     * @return list<array{id: int, key: string, name: string, linked: bool, label: string, place: ?string, summary: string}>
     */
    #[Computed]
    public function lineup(): array
    {
        $lineup = [];

        foreach ($this->blocks as $block) {
            foreach ($block->items as $index => $item) {
                $lineup[] = [
                    'id' => $item->id,
                    'key' => $item->exercise_key,
                    'name' => $item->exercise()->name,
                    'linked' => $item->linked,
                    'label' => $block->label($index),
                    'place' => $block->place($index),
                    'summary' => $block->summary(),
                ];
            }
        }

        return $lineup;
    }

    #[Computed]
    public function activation(): WorkoutActivation
    {
        return app(SummarizeActivation::class)->handle($this->items->map(fn (WorkoutItem $item) => $item->exercise()));
    }

    /**
     * @return list<Block>
     */
    #[Computed]
    public function blocks(): array
    {
        return Block::split($this->items);
    }

    #[On('workout-item-moved')]
    public function moveItem(int $itemId, int $position, MoveWorkoutItem $move): void
    {
        $this->authorizeEdit();

        $move->handle($this->workout, $itemId, $position);

        $this->changed();
    }

    #[On('workout-item-removed')]
    public function removeItem(int $itemId, RemoveWorkoutItem $remove): void
    {
        $this->authorizeEdit();

        $remove->handle($this->workout, $itemId);

        $this->changed();
    }

    #[On('workout-item-linked')]
    public function linkItem(int $itemId, bool $linked, LinkWorkoutItem $link): void
    {
        $this->authorizeEdit();

        $link->handle($this->workout, $itemId, $linked);

        $this->changed();
    }

    abstract protected function authorizeEdit(): void;

    protected function changed(): void
    {
        $this->forgetItems();
    }

    protected function forgetItems(): void
    {
        unset($this->items, $this->lineup, $this->blocks, $this->activation);
    }
}
