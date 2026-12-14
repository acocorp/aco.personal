<?php

use App\Actions\Programs\SummarizeActivation;
use App\Data\WorkoutActivation;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Student;
use App\Models\Workout;
use App\Models\WorkoutItem;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public int $workoutId;

    public function mount(string $label): void
    {
        $workout = $this->program()?->workouts()->where('label', strtoupper($label))->first();
        abort_if($workout === null, 404);

        $this->workoutId = $workout->id;
    }

    private function program(): ?Program
    {
        /** @var Student $student */
        $student = auth('student')->user();

        return $student->currentProgram();
    }

    #[Computed]
    public function workout(): Workout
    {
        $workout = $this->program()?->workouts()->whereKey($this->workoutId)->first();
        abort_if($workout === null, 404);

        return $workout;
    }

    /**
     * @return Collection<int, WorkoutItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->workout->items()->get();
    }

    #[Computed]
    public function activation(): WorkoutActivation
    {
        return app(SummarizeActivation::class)->handle($this->items->map(fn (WorkoutItem $item) => $item->exercise()));
    }

    public function render()
    {
        return $this->view()->layout('layouts::student')->title($this->workout->title());
    }
}; ?>

@php
    $workout = $this->workout;
    $items = $this->items;
    $index = $workout->program->workouts()->pluck('id')->search($workout->id);
    $letter = ProgramTemplate::letter(is_int($index) ? $index : 0);
@endphp

<div class="space-y-8">
    <header class="space-y-2">
        <a href="{{ route('student.home') }}" wire:navigate class="inline-flex items-center gap-1 rounded-md text-sm text-ink-subtle hover:text-ink focus-ring" data-test="student-back">
            <flux:icon.arrow-left variant="micro" class="size-3.5" />{{ $workout->program->name }}
        </a>
        <div class="eyebrow">{{ __('Workout :label', ['label' => $letter]) }}</div>
        <h1 class="text-xl font-semibold tracking-wide text-ink uppercase sm:text-[1.375rem]" data-test="student-workout-title">{{ $workout->title() }}</h1>
        <x-aco.meta class="text-sm tabular-nums text-ink-muted" :items="[
            trans_choice(':count exercise|:count exercises', $items->count()),
            $workout->days(),
        ]" />
        <x-workout.prescriber :user="$workout->program->author ?? auth('student')->user()->responsible" />
    </header>

    <x-aco.section :title="__('Exercises')">
        @if ($items->isEmpty())
            <x-aco.empty-state icon="queue-list" :title="__('This workout has no exercises yet.')" />
        @else
            <x-workout.exercise-list :items="$items" />
        @endif
    </x-aco.section>

    @if ($items->isNotEmpty())
        <x-aco.section :title="__('Muscle activation')" :description="__('Areas this workout trains, by number of exercises.')">
            <x-workout.activation-map :activation="$this->activation" />
        </x-aco.section>
    @endif
</div>
