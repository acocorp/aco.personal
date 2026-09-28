<?php

use App\Actions\Exercises\SummarizeExerciseUsage;
use App\Data\CatalogExercise;
use App\Models\ExerciseFavorite;
use App\Services\ExerciseCatalog;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The exercise's details, opened from any exercise thumb in the app, in a drawer
 * so the page behind stays put: the movement, the muscles on the body map, how
 * often the team uses it, what to swap it for, and the way to a workout.
 */
new class extends Component {
    public ?string $key = null;

    #[On('show-exercise')]
    public function show(string $key): void
    {
        $this->key = $key;
        unset($this->exercise, $this->alternatives, $this->favorite);

        if ($this->exercise !== null) {
            Flux::modal('exercise-preview')->show();
        }
    }

    #[Computed]
    public function exercise(): ?CatalogExercise
    {
        return $this->key ? app(ExerciseCatalog::class)->find($this->key) : null;
    }

    /**
     * @return array{uses: int, last: CarbonImmutable}|null
     */
    #[Computed]
    public function usage(): ?array
    {
        return $this->key ? app(SummarizeExerciseUsage::class)->handle()->get($this->key) : null;
    }

    /**
     * @return Collection<int, CatalogExercise>
     */
    #[Computed]
    public function alternatives(): Collection
    {
        return $this->exercise ? app(ExerciseCatalog::class)->alternativesFor($this->exercise) : collect();
    }

    #[Computed]
    public function favorite(): bool
    {
        return $this->key !== null && isset(ExerciseFavorite::keysForCurrentUser()[$this->key]);
    }

    public function toggleFavorite(): void
    {
        abort_if($this->exercise === null, 404);

        ExerciseFavorite::toggleForCurrentUser($this->exercise->key());

        unset($this->favorite);
        $this->dispatch('favorites-changed');
    }

    public function addToWorkout(): void
    {
        abort_if($this->exercise === null, 404);

        Flux::modal('exercise-preview')->close();
        $this->dispatch('add-to-workout', keys: [$this->exercise->key()]);
    }
}; ?>

<div>
    <x-kronofit.drawer name="exercise-preview" size="lg">
        @if ($exercise = $this->exercise)
            @php
                $catalog = app(App\Services\ExerciseCatalog::class);
                $animation = $catalog->animationFor($exercise);
                $aliases = $catalog->aliasesFor($exercise->key());
                $level = App\Enums\ExerciseLevel::tryFrom((string) $exercise->level);
                $mechanic = App\Enums\ExerciseMechanic::tryFrom((string) $exercise->mechanic);
            @endphp

            <x-slot:heading>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-ink">{{ $exercise->name }}</h2>
                    @if ($exercise->isCustom())
                        <x-kronofit.badge tone="info">{{ __('Custom') }}</x-kronofit.badge>
                    @endif
                </div>
                @if ($exercise->nameEn && $exercise->nameEn !== $exercise->name)
                    <p class="mt-0.5 text-sm text-ink-muted">{{ $exercise->nameEn }}</p>
                @endif
            </x-slot:heading>

            <div class="space-y-6" data-test="exercise-preview">
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" variant="primary" icon="plus" wire:click="addToWorkout" data-test="preview-add-to-workout">{{ __('Add to a workout') }}</flux:button>
                    <flux:button size="sm" :icon="$this->favorite ? 'star' : 'star'" :icon:variant="$this->favorite ? 'solid' : 'outline'" wire:click="toggleFavorite" :aria-pressed="$this->favorite ? 'true' : 'false'" data-test="preview-favorite">
                        {{ $this->favorite ? __('Favorite') : __('Add to favorites') }}
                    </flux:button>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div @class([
                        'grid aspect-square place-items-center overflow-hidden rounded-lg ring-1 ring-line',
                        'bg-white' => $animation,
                        'bg-surface-2' => ! $animation,
                    ])>
                        @if ($animation)
                            <img src="{{ $animation }}" alt="{{ __('How to do :name', ['name' => $exercise->name]) }}" class="size-full object-contain" data-test="exercise-preview-picture" />
                        @else
                            <p class="px-6 text-center text-sm text-ink-subtle">{{ __('No reference picture for this exercise yet.') }}</p>
                        @endif
                    </div>

                    <div class="flex aspect-square flex-col items-center justify-center gap-4 rounded-lg bg-surface-2 p-4 ring-1 ring-line">
                        <x-exercise.body-map :exercise="$exercise" class="h-[78%]" />
                        <div class="flex gap-4 text-xs text-ink-subtle">
                            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: var(--bm-primary)"></span>{{ __('Main') }}</span>
                            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: var(--bm-secondary)"></span>{{ __('Auxiliary') }}</span>
                        </div>
                    </div>
                </div>

                <dl class="grid grid-cols-2 gap-x-6 gap-y-4 text-sm">
                    <div class="col-span-2 sm:col-span-1">
                        <dt class="eyebrow">{{ __('Main muscles') }}</dt>
                        <dd class="mt-1 text-ink">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') ?: '—' }}</dd>
                    </div>
                    <div class="col-span-2 sm:col-span-1">
                        <dt class="eyebrow">{{ __('Auxiliary muscles') }}</dt>
                        <dd class="mt-1 text-ink">{{ collect($exercise->auxMuscles)->pluck('name')->implode(', ') ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">{{ __('Equipment') }}</dt>
                        <dd class="mt-1 text-ink">{{ implode(', ', $exercise->equipment) ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">{{ __('Level') }}</dt>
                        <dd class="mt-1 text-ink">{{ $level?->label() ?? ($exercise->level ? Str::ucfirst($exercise->level) : '—') }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">{{ __('Mechanic') }}</dt>
                        <dd class="mt-1 text-ink">{{ $mechanic?->label() ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">{{ __('Team use') }}</dt>
                        <dd class="mt-1 text-ink">
                            @if ($usage = $this->usage)
                                {{ trans_choice(':count use|:count uses', $usage['uses']) }}
                                <span class="text-ink-subtle">· {{ __('Last: :when', ['when' => $usage['last']->isToday() ? __('today') : ($usage['last']->isYesterday() ? __('yesterday') : $usage['last']->diffForHumans())]) }}</span>
                            @else
                                {{ __('Not used yet') }}
                            @endif
                        </dd>
                    </div>
                    @if ($aliases)
                        <div class="col-span-2">
                            <dt class="eyebrow">{{ __('Aliases') }}</dt>
                            <dd class="mt-1.5 flex flex-wrap gap-1.5">
                                @foreach ($aliases as $alias)
                                    <x-kronofit.chip wire:key="preview-alias-{{ $loop->index }}">{{ $alias }}</x-kronofit.chip>
                                @endforeach
                            </dd>
                        </div>
                    @endif
                </dl>

                @if ($this->alternatives->isNotEmpty())
                    <x-kronofit.section :title="__('Alternatives')" :description="__('Same main muscles, to swap in when the equipment is taken.')">
                        <x-kronofit.rows>
                            @foreach ($this->alternatives as $alternative)
                                <x-kronofit.row dense :action="'show(\''.$alternative->key().'\')'" wire:key="alternative-{{ $alternative->key() }}" data-test="exercise-alternative">
                                    <x-slot:leading><x-exercise.thumb :exercise="$alternative" size="sm" :interactive="false" /></x-slot:leading>
                                    {{ $alternative->name }}
                                    <x-slot:meta>{{ collect($alternative->primaryMuscles)->pluck('name')->implode(' · ') }}</x-slot:meta>
                                </x-kronofit.row>
                            @endforeach
                        </x-kronofit.rows>
                    </x-kronofit.section>
                @endif
            </div>
        @endif
    </x-kronofit.drawer>
</div>
