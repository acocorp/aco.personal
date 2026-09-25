<?php

use App\Data\CatalogExercise;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\CustomExercise;
use App\Models\ExerciseAlias;
use App\Services\ExerciseCatalog;
use App\Services\KronoGymApi;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Exercises')] class extends Component {
    use InteractsWithTeamPersonals;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $group = '';

    public ?int $editingId = null;

    public string $name = '';

    /** @var list<string> */
    public array $primaryMuscles = [];

    /** @var list<string> */
    public array $auxMuscles = [];

    public string $equipment = '';

    public ?string $aliasKey = null;

    public string $newAlias = '';

    /**
     * Search results, or the team's custom exercises when nothing was typed.
     *
     * @return Collection<int, CatalogExercise>
     */
    #[Computed]
    public function exercises(): Collection
    {
        if (trim($this->search) === '' && $this->group === '') {
            return CustomExercise::orderBy('name')->get()->map->toCatalogExercise();
        }

        return app(ExerciseCatalog::class)->search($this->search, $this->group ?: null);
    }

    /**
     * @return Collection<string, string>
     */
    #[Computed]
    public function groups(): Collection
    {
        return app(KronoGymApi::class)->muscleGroups();
    }

    /**
     * Muscles grouped by region, for the custom exercise form.
     *
     * @return Collection<string, Collection<int, array{slug: string, name: string, group: string}>>
     */
    #[Computed]
    public function musclesByGroup(): Collection
    {
        return app(KronoGymApi::class)->muscles()->groupBy('group')->sortKeys();
    }

    #[Computed]
    public function aliasExercise(): ?CatalogExercise
    {
        return $this->aliasKey ? app(ExerciseCatalog::class)->find($this->aliasKey) : null;
    }

    /**
     * @return Collection<int, ExerciseAlias>
     */
    #[Computed]
    public function aliases(): Collection
    {
        return $this->aliasKey
            ? ExerciseAlias::where('exercise_key', $this->aliasKey)->orderBy('alias')->get()
            : collect();
    }

    public function create(): void
    {
        Gate::authorize('create', CustomExercise::class);

        $this->reset('editingId', 'name', 'primaryMuscles', 'auxMuscles', 'equipment');
        $this->resetValidation();

        Flux::modal('exercise-form')->show();
    }

    public function edit(int $exerciseId): void
    {
        $exercise = CustomExercise::findOrFail($exerciseId);
        Gate::authorize('update', $exercise);

        $this->editingId = $exercise->id;
        $this->name = $exercise->name;
        $this->primaryMuscles = array_column($exercise->primary_muscles, 'slug');
        $this->auxMuscles = array_column($exercise->aux_muscles, 'slug');
        $this->equipment = (string) $exercise->equipment;
        $this->resetValidation();

        Flux::modal('exercise-form')->show();
    }

    public function save(): void
    {
        $exercise = $this->editingId ? CustomExercise::findOrFail($this->editingId) : null;
        $exercise ? Gate::authorize('update', $exercise) : Gate::authorize('create', CustomExercise::class);

        $muscles = app(KronoGymApi::class)->muscles()->keyBy('slug');

        $this->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('custom_exercises', 'name')->where('team_id', Auth::user()->current_team_id)->ignore($exercise?->id),
            ],
            'primaryMuscles' => ['required', 'array', 'min:1'],
            'primaryMuscles.*' => ['string', Rule::in($muscles->keys()->all())],
            'auxMuscles' => ['array'],
            'auxMuscles.*' => ['string', Rule::in($muscles->keys()->all())],
            'equipment' => ['nullable', 'string', 'max:80'],
        ]);

        $pick = fn (array $slugs) => array_values(array_map(fn (string $slug) => $muscles[$slug], $slugs));

        $attributes = [
            'name' => $this->name,
            'primary_muscles' => $pick($this->primaryMuscles),
            'aux_muscles' => $pick(array_values(array_diff($this->auxMuscles, $this->primaryMuscles))),
            'equipment' => blank($this->equipment) ? null : $this->equipment,
        ];

        $exercise ? $exercise->update($attributes) : CustomExercise::create($attributes);

        Flux::modal('exercise-form')->close();
        Flux::toast(variant: 'success', text: __('Exercise saved.'));

        unset($this->exercises);
    }

    public function delete(int $exerciseId): void
    {
        $exercise = CustomExercise::findOrFail($exerciseId);
        Gate::authorize('delete', $exercise);

        ExerciseAlias::where('exercise_key', $exercise->toCatalogExercise()->key())->delete();
        $exercise->delete();

        Flux::toast(variant: 'success', text: __('Exercise deleted. Workouts that use it keep a copy.'));

        unset($this->exercises);
    }

    public function openAliases(string $key): void
    {
        abort_if(app(ExerciseCatalog::class)->find($key) === null, 404);

        $this->aliasKey = $key;
        $this->reset('newAlias');
        $this->resetValidation();

        Flux::modal('exercise-aliases')->show();
    }

    public function addAlias(): void
    {
        abort_if($this->aliasExercise === null, 404);

        $this->validate(['newAlias' => ['required', 'string', 'max:80']]);

        ExerciseAlias::firstOrCreate([
            'exercise_key' => $this->aliasKey,
            'alias' => ExerciseCatalog::normalize($this->newAlias),
        ]);

        $this->reset('newAlias');
        app(ExerciseCatalog::class)->forgetAliases();
        unset($this->aliases, $this->exercises);
    }

    public function removeAlias(int $aliasId): void
    {
        ExerciseAlias::whereKey($aliasId)->delete();

        app(ExerciseCatalog::class)->forgetAliases();
        unset($this->aliases, $this->exercises);
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Exercises') }}</flux:heading>
            <flux:subheading>{{ __('Search the catalog the way you talk at the gym, or add your own exercises.') }}</flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create" data-test="new-exercise-button">{{ __('New exercise') }}</flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('e.g., puxada, cadeira extensora, stiff')" class="sm:max-w-sm" data-test="exercise-search" />

        <flux:select wire:model.live="group" class="sm:max-w-48">
            <flux:select.option value="">{{ __('All regions') }}</flux:select.option>
            @foreach ($this->groups as $slug => $label)
                <flux:select.option :value="$slug">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if (trim($search) === '' && $group === '')
        <flux:heading size="sm" class="text-zinc-500">{{ __('Your custom exercises') }}</flux:heading>
    @endif

    <div class="space-y-2">
        @forelse ($this->exercises as $exercise)
            <div wire:key="exercise-{{ $exercise->key() }}" class="flex items-start justify-between gap-4 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900" data-test="exercise-row">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium">{{ $exercise->name }}</span>
                        @if ($exercise->isCustom())
                            <flux:badge size="sm" color="sky">{{ __('Custom') }}</flux:badge>
                        @endif
                    </div>
                    @if ($exercise->nameEn && $exercise->nameEn !== $exercise->name)
                        <flux:text class="text-xs">{{ $exercise->nameEn }}</flux:text>
                    @endif
                    <flux:text class="whitespace-normal text-sm">
                        {{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}@if ($exercise->auxMuscles) <span class="text-zinc-400">+ {{ collect($exercise->auxMuscles)->pluck('name')->implode(', ') }}</span>@endif
                    </flux:text>
                    @if ($aliases = app(App\Services\ExerciseCatalog::class)->aliasesFor($exercise->key()))
                        <div class="flex flex-wrap gap-1">
                            @foreach ($aliases as $alias)
                                <flux:badge size="sm" color="zinc">{{ $alias }}</flux:badge>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="flex shrink-0 gap-1">
                    <flux:tooltip :content="__('Aliases')">
                        <flux:button variant="ghost" size="sm" icon="tag" wire:click="openAliases('{{ $exercise->key() }}')" :aria-label="__('Aliases')" />
                    </flux:tooltip>
                    @if ($exercise->isCustom() && $this->managesTeam)
                        <flux:button variant="ghost" size="sm" icon="pencil" wire:click="edit({{ $exercise->ref }})" :aria-label="__('Edit :name', ['name' => $exercise->name])" />
                        <flux:button variant="ghost" size="sm" icon="trash" wire:click="delete({{ $exercise->ref }})" wire:confirm="{{ __('Delete :name?', ['name' => $exercise->name]) }}" :aria-label="__('Delete :name', ['name' => $exercise->name])" />
                    @endif
                </div>
            </div>
        @empty
            <div class="rounded-lg border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700" data-test="exercises-empty">
                <flux:heading>
                    {{ trim($search) === '' && $group === '' ? __('No custom exercises yet. Search the catalog above.') : __('No exercise found. Try another name or create it.') }}
                </flux:heading>
            </div>
        @endforelse
    </div>

    <flux:modal name="exercise-form" focusable class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Edit exercise') : __('New exercise') }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" :label="__('Name')" required data-test="exercise-name" />
                <flux:input wire:model="equipment" :label="__('Equipment')" :placeholder="__('e.g., cable, machine, band')" />
            </div>

            @if ($this->musclesByGroup->isEmpty())
                <flux:callout icon="exclamation-triangle" color="amber">
                    <flux:callout.text>{{ __('The muscle list is unavailable right now. Try again in a few minutes.') }}</flux:callout.text>
                </flux:callout>
            @else
                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:checkbox.group wire:model="primaryMuscles" :label="__('Main muscles')" :description="__('Used to warn about restrictions.')">
                        @foreach ($this->musclesByGroup as $groupSlug => $muscles)
                            <flux:text class="mt-2 text-xs font-medium uppercase">{{ App\Services\KronoGymApi::groupLabel($groupSlug) }}</flux:text>
                            @foreach ($muscles as $muscle)
                                <flux:checkbox :value="$muscle['slug']" :label="$muscle['name']" />
                            @endforeach
                        @endforeach
                    </flux:checkbox.group>

                    <flux:checkbox.group wire:model="auxMuscles" :label="__('Auxiliary muscles')" :description="__('Stabilizers and helpers.')">
                        @foreach ($this->musclesByGroup as $groupSlug => $muscles)
                            <flux:text class="mt-2 text-xs font-medium uppercase">{{ App\Services\KronoGymApi::groupLabel($groupSlug) }}</flux:text>
                            @foreach ($muscles as $muscle)
                                <flux:checkbox :value="$muscle['slug']" :label="$muscle['name']" />
                            @endforeach
                        @endforeach
                    </flux:checkbox.group>
                </div>
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="exercise-save">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="exercise-aliases" focusable class="max-w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Aliases') }}</flux:heading>
                <flux:subheading>
                    {{ __('The names your team uses for :name. They show up in searches.', ['name' => $this->aliasExercise?->name]) }}
                </flux:subheading>
            </div>

            <div class="flex flex-wrap gap-2">
                @forelse ($this->aliases as $alias)
                    <flux:badge wire:key="alias-{{ $alias->id }}">
                        {{ $alias->alias }}
                        <flux:badge.close wire:click="removeAlias({{ $alias->id }})" :aria-label="__('Remove :name', ['name' => $alias->alias])" />
                    </flux:badge>
                @empty
                    <flux:text>{{ __('No aliases yet.') }}</flux:text>
                @endforelse
            </div>

            <form wire:submit="addAlias" class="flex gap-2">
                <flux:input wire:model="newAlias" :placeholder="__('e.g., puxada aberta')" maxlength="80" data-test="alias-input" />
                <flux:button type="submit" icon="plus" :aria-label="__('Add alias')" />
            </form>
            <flux:error name="newAlias" />
        </div>
    </flux:modal>
</section>
