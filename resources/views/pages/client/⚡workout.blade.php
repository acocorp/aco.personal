<?php

use App\Actions\Programs\SummarizeActivation;
use App\Data\WorkoutActivation;
use App\Enums\SessionStatus;
use App\Livewire\Concerns\StartsTraining;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Client;
use App\Models\Workout;
use App\Models\WorkoutItem;
use App\Models\WorkoutSession;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use StartsTraining;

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
        /** @var Client $client */
        $client = auth('client')->user();

        return $client->currentProgram();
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
    public function logged(): ?WorkoutSession
    {
        /** @var Client $client */
        $client = auth('client')->user();

        return $client->sessions()
            ->where('workout_id', $this->workoutId)
            ->where('performed_on', now()->toDateString())
            ->where('status', '!=', SessionStatus::Skipped)
            ->with('items.sets')
            ->first();
    }

    #[Computed]
    public function activation(): WorkoutActivation
    {
        return app(SummarizeActivation::class)->handle($this->items->map(fn (WorkoutItem $item) => $item->exercise()));
    }

    public function render()
    {
        return $this->view()->layout('layouts::client')->title($this->workout->title());
    }
}; ?>

@php
    $workout = $this->workout;
    $items = $this->items;
    $index = $workout->program->workouts()->pluck('id')->search($workout->id);
    $letter = ProgramTemplate::letter(is_int($index) ? $index : 0);
    $training = auth('client')->user()->training()->first();
@endphp

<div @class(['space-y-8', 'pb-24' => $items->isNotEmpty() && ! $this->logged])>
    <header class="space-y-2">
        <a href="{{ route('client.home') }}" wire:navigate class="inline-flex items-center gap-1 rounded-md text-sm text-ink-subtle hover:text-ink focus-ring" data-test="client-back">
            <flux:icon.arrow-left variant="micro" class="size-3.5" />{{ $workout->program->name }}
        </a>
        @unless ($this->logged)
            <div class="eyebrow">{{ __('Workout :label', ['label' => $letter]) }}</div>
            <h1 class="text-xl font-semibold tracking-wide text-ink uppercase sm:text-[1.375rem]" data-test="client-workout-title">{{ $workout->title() }}</h1>
            <x-aco.meta class="text-sm tabular-nums text-ink-muted" :items="[
                trans_choice(':count exercise|:count exercises', $items->count()),
                $workout->days(),
            ]" />
            <x-workout.prescriber :user="$workout->program->author ?? auth('client')->user()->responsible" />
        @endunless
    </header>

    @if ($session = $this->logged)
        <x-workout.recap
            heading="h1"
            :letter="$letter"
            :title="$workout->name ?: __('Workout :label', ['label' => $letter])"
            :eyebrow="$session->performed_on->translatedFormat('l, d/m').' · '.($session->status === SessionStatus::Done ? __('workout done') : __('partial workout'))"
            :done="$session->items->sum(fn ($item) => $item->sets_done ?? 0)"
            :total="$items->sum('sets')"
            :minutes="$session->duration ? max(1, intdiv($session->duration, 60)) : null"
            :volume="$session->volume()"
            :rows="App\Data\Recap::session($session, $items)"
        >
            @if ($session->difficulty || $session->feedback)
                <x-aco.section :title="__('How was the workout?')" data-test="client-workout-effort">
                    @if ($session->difficulty)
                        <p class="flex items-baseline gap-2 text-sm text-ink-muted">
                            <span class="headline text-[1.75rem] leading-none text-ink">{{ $session->difficulty->value }}/5</span>
                            {{ $session->difficulty->label() }}
                        </p>
                    @endif
                    @if ($session->feedback)
                        <p class="text-sm whitespace-pre-line text-ink">{{ $session->feedback }}</p>
                    @endif
                </x-aco.section>
            @endif
        </x-workout.recap>
    @else
        <x-aco.section :title="__('Exercises')">
            @if ($items->isEmpty())
                <x-aco.empty-state icon="queue-list" :title="__('This workout has no exercises yet.')" />
            @else
                <x-workout.exercise-list :items="$items" />
            @endif
        </x-aco.section>
    @endif

    @if ($items->isNotEmpty() && ! $session)
        <x-aco.section :title="__('Muscle activation')" :description="__('Areas this workout trains, by number of exercises.')">
            <x-workout.activation-map :activation="$this->activation" />
        </x-aco.section>

        <x-aco.dock fixed>
            @if ($training?->workout_id === $workout->id)
                <flux:button variant="primary" icon="play" :href="route('client.training')" wire:navigate class="min-h-14 w-full tracking-wide uppercase" data-test="client-continue">{{ __('Continue workout :label', ['label' => $letter]) }}</flux:button>
            @elseif ($training)
                <flux:button
                    variant="primary"
                    icon="play"
                    wire:click="start({{ $workout->id }})"
                    wire:aco-confirm="{{ __('Start workout :label instead?', ['label' => $letter]) }}"
                    data-confirm-body="{{ __('The workout in progress is thrown away.') }}"
                    data-confirm-label="{{ __('Start workout :label', ['label' => $letter]) }}"
                    class="min-h-14 w-full tracking-wide uppercase"
                    data-test="client-start"
                >{{ __('Start workout :label', ['label' => $letter]) }}</flux:button>
            @else
                <flux:button variant="primary" icon="play" wire:click="start({{ $workout->id }})" class="min-h-14 w-full tracking-wide uppercase" data-test="client-start">{{ __('Start workout :label', ['label' => $letter]) }}</flux:button>
            @endif
        </x-aco.dock>
    @endif
</div>
