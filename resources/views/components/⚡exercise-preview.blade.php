<?php

use App\Data\CatalogExercise;
use App\Services\ExerciseCatalog;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The exercise reference, opened from any exercise thumb in the app:
 * its picture, the muscles it works on the body map, and its equipment.
 */
new class extends Component {
    public ?string $key = null;

    #[On('show-exercise')]
    public function show(string $key): void
    {
        $this->key = $key;
        unset($this->exercise);

        if ($this->exercise !== null) {
            Flux::modal('exercise-preview')->show();
        }
    }

    #[Computed]
    public function exercise(): ?CatalogExercise
    {
        return $this->key ? app(ExerciseCatalog::class)->find($this->key) : null;
    }
}; ?>

<div>
    <flux:modal name="exercise-preview" class="w-full max-w-2xl">
        @if ($exercise = $this->exercise)
            @php($animation = app(App\Services\ExerciseCatalog::class)->animationFor($exercise))

            <div class="space-y-5" data-test="exercise-preview">
                <div class="pe-8">
                    <flux:heading size="lg">{{ $exercise->name }}</flux:heading>
                    @if ($exercise->nameEn && $exercise->nameEn !== $exercise->name)
                        <flux:subheading>{{ $exercise->nameEn }}</flux:subheading>
                    @endif
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div @class([
                        'grid aspect-square place-items-center overflow-hidden rounded-xl ring-1 ring-zinc-200 dark:ring-zinc-700',
                        'bg-white' => $animation,
                        'bg-zinc-50 dark:bg-white/5' => ! $animation,
                    ])>
                        @if ($animation)
                            <img src="{{ $animation }}" alt="{{ __('How to do :name', ['name' => $exercise->name]) }}" class="size-full object-contain" data-test="exercise-preview-picture" />
                        @else
                            <flux:text class="px-6 text-center text-sm">{{ __('No reference picture for this exercise yet.') }}</flux:text>
                        @endif
                    </div>

                    <div class="flex aspect-square flex-col items-center justify-center gap-4 rounded-xl bg-zinc-50 p-4 dark:bg-white/5">
                        <x-exercise.body-map :exercise="$exercise" class="h-[80%]" />
                        <div class="flex gap-4 text-xs text-zinc-500">
                            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: var(--bm-primary)"></span>{{ __('Main') }}</span>
                            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: var(--bm-secondary)"></span>{{ __('Auxiliary') }}</span>
                        </div>
                    </div>
                </div>

                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-zinc-500">{{ __('Main muscles') }}</dt>
                        <dd>{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('Auxiliary muscles') }}</dt>
                        <dd>{{ collect($exercise->auxMuscles)->pluck('name')->implode(', ') ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('Equipment') }}</dt>
                        <dd>{{ implode(', ', $exercise->equipment) ?: '—' }}</dd>
                    </div>
                    @if ($exercise->level)
                        <div>
                            <dt class="text-zinc-500">{{ __('Level') }}</dt>
                            <dd>{{ match ($exercise->level) {
                                'iniciante' => __('Beginner'),
                                'intermediario' => __('Intermediate'),
                                'avancado' => __('Advanced'),
                                default => Str::ucfirst($exercise->level),
                            } }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
        @endif
    </flux:modal>
</div>
