<?php

use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\MoveWorkoutItem;
use App\Data\CatalogExercise;
use App\Enums\RestrictionSeverity;
use App\Livewire\Concerns\BuildsWorkout;
use App\Livewire\Concerns\ManagesWorkoutForm;
use App\Models\Program;
use App\Models\Client;
use App\Models\ClientRestriction;
use App\Models\Workout;
use App\Models\WorkoutItem;
use App\Services\ExerciseCatalog;
use App\Services\RestrictionChecker;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    use BuildsWorkout, ManagesWorkoutForm;

    #[Locked]
    public Client $client;

    #[Locked]
    public Program $program;

    #[Locked]
    public Workout $workout;

    public ?string $pendingKey = null;

    public function mount(Client $client, Program $program, Workout $workout): void
    {
        abort_unless($program->client_id === $client->id && $workout->program_id === $program->id, 404);
        Gate::authorize('view', $program);

        $this->client = $client;
        $this->program = $program;
        $this->workout = $workout;
    }

    /**
     * @return Collection<int, ClientRestriction>
     */
    #[Computed]
    public function restrictions(): Collection
    {
        return $this->client->restrictions()->get();
    }

    #[Computed]
    public function pendingExercise(): ?CatalogExercise
    {
        return $this->pendingKey ? app(ExerciseCatalog::class)->find($this->pendingKey) : null;
    }

    /**
     * @return list<array{name: string, severity: string, label: string, primary: bool}>
     */
    public function conflictsFor(WorkoutItem $item): array
    {
        $checker = app(RestrictionChecker::class);
        $exercise = $item->exercise();

        return $checker->conflicts($exercise, $this->restrictions)
            ->map(fn (ClientRestriction $restriction) => [
                'name' => $restriction->target_name,
                'severity' => $restriction->severity->value,
                'label' => $restriction->severity->label(),
                'primary' => $checker->hitsPrimary($exercise, $restriction),
            ])
            ->all();
    }

    #[On('exercise-picked')]
    public function addExercise(string $key, AddWorkoutItem $addItem): void
    {
        Gate::authorize('update', $this->program);

        $exercise = app(ExerciseCatalog::class)->find($key);
        abort_if($exercise === null, 404);

        $avoid = app(RestrictionChecker::class)->conflicts($exercise, $this->restrictions)
            ->contains(fn (ClientRestriction $restriction) => $restriction->severity === RestrictionSeverity::Avoid);

        if ($avoid && $this->pendingKey !== $key) {
            $this->pendingKey = $key;
            Flux::modal('confirm-conflict')->show();

            return;
        }

        $addItem->handle($this->workout, $exercise);

        $this->reset('pendingKey');
        Flux::modal('confirm-conflict')->close();
        Flux::toast(variant: 'success', text: __(':name added to :workout.', ['name' => $exercise->name, 'workout' => $this->workout->title()]));
        $this->forgetItems();
    }

    public function confirmPending(AddWorkoutItem $addItem): void
    {
        if ($this->pendingKey !== null) {
            $this->addExercise($this->pendingKey, $addItem);
        }
    }

    #[On('workout-item-moved')]
    public function moveItem(int $itemId, int $position, MoveWorkoutItem $move): void
    {
        Gate::authorize('update', $this->program);

        $move->handle($this->workout, $itemId, $position);

        $this->forgetItems();
    }

    #[On('workout-item-removed')]
    public function removeItem(int $itemId): void
    {
        Gate::authorize('update', $this->program);

        $this->workout->items()->whereKey($itemId)->delete();

        $this->forgetItems();
    }

    public function editWorkout(): void
    {
        Gate::authorize('update', $this->program);

        $this->openWorkoutForm($this->workout);
    }

    public function saveWorkout(): void
    {
        Gate::authorize('update', $this->program);

        $this->workout->update($this->validatedWorkout());

        Flux::modal('workout-form')->close();
        Flux::toast(variant: 'success', text: __('Workout saved.'));
    }

    public function deleteWorkout(): void
    {
        Gate::authorize('update', $this->program);

        $this->workout->delete();

        Flux::toast(variant: 'success', text: __('Workout deleted.'));

        $this->redirectRoute('programs.show', ['client' => $this->client, 'program' => $this->program], navigate: true);
    }

    public function render()
    {
        return $this->view()->title($this->workout->title().' · '.$this->client->name);
    }
}; ?>

<x-aco.page :title="$workout->title()">
    <x-slot:context>
        <flux:link :href="route('clients.index')" wire:navigate variant="subtle" class="shrink-0 text-sm">{{ __('Clients') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('clients.show', $client)" wire:navigate variant="subtle" class="min-w-0 truncate text-sm">{{ $client->name }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('clients.show', $client).'#fases'" wire:navigate variant="subtle" class="shrink-0 text-sm" data-test="crumb-phases">{{ __('Phases') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('programs.show', ['client' => $client, 'program' => $program])" wire:navigate variant="subtle" class="min-w-0 truncate text-sm" data-test="crumb-phase">{{ $program->name }}</flux:link>
    </x-slot:context>

    <x-slot:badges>
        <x-aco.badge :tone="$workout->weekdays->isNotEmpty() ? 'solid' : 'neutral'" data-test="workout-day">{{ $workout->days() ?? __('Any day') }}</x-aco.badge>
    </x-slot:badges>

    <x-slot:meta>
        {{ trans_choice(':count exercise|:count exercises', $this->items->count()) }} · {{ __('Program :name', ['name' => $program->name]) }}
    </x-slot:meta>

    <x-slot:actions>
        <flux:button size="sm" icon="user" x-on:click="$dispatch('aco-side-panel', 'client-summary')" data-test="open-client-summary">{{ __('Client details') }}</flux:button>
        @can('update', $program)
            <flux:button size="sm" icon="clipboard-document-check" :href="route('sessions.create', ['client' => $client, 'treino' => $workout->id])" wire:navigate data-test="workout-log">{{ __('Log workout') }}</flux:button>
            <flux:dropdown align="end">
                <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions')" />
                <flux:menu>
                    <flux:menu.item icon="pencil" wire:click="editWorkout" data-test="workout-edit">{{ __('Edit name and day') }}</flux:menu.item>
                    <flux:menu.separator />
                    <flux:menu.item
                        icon="trash"
                        variant="danger"
                        wire:click="deleteWorkout"
                        wire:aco-confirm="{{ __('Delete :name and its exercises?', ['name' => $workout->title()]) }}"
                        data-confirm-label="{{ __('Delete') }}"
                    >{{ __('Delete workout') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @endcan
    </x-slot:actions>

    <x-client.with-summary :client="$client" :program="$program" :docked="false">
        <div @class(['grid items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_20rem]' => $this->items->isNotEmpty()])>
            <div class="min-w-0 space-y-8">
                <x-aco.section :title="__('Exercises')" :count="$this->items->count() ?: null">
                    @can('update', $program)
                        @if ($this->items->isNotEmpty())
                            <x-slot:actions>
                                <flux:button size="sm" variant="primary" icon="plus" x-on:click="Livewire.dispatch('open-exercise-picker')" data-test="open-exercise-picker">{{ __('Add exercise') }}</flux:button>
                            </x-slot:actions>
                        @endif
                    @endcan

                    @if ($this->items->isEmpty())
                        <x-aco.empty-state icon="queue-list" :title="__('No exercises in :name yet.', ['name' => $workout->title()])" :description="__('Search the catalog with every filter. Exercises that hit a restriction of :name are flagged.', ['name' => $client->name])" data-test="workout-empty">
                            @can('update', $program)
                                <x-slot:actions>
                                    <flux:button size="sm" variant="primary" icon="plus" x-on:click="Livewire.dispatch('open-exercise-picker')" data-test="open-exercise-picker">{{ __('Add exercise') }}</flux:button>
                                </x-slot:actions>
                            @endcan
                        </x-aco.empty-state>
                    @else
                        <x-aco.reorder-list handler="moveItem" :label="__('Exercises of :name', ['name' => $workout->title()])">
                            @foreach ($this->items as $item)
                                @php
                                    $conflicts = $this->conflictsFor($item);
                                    $avoid = collect($conflicts)->contains('severity', 'avoid');
                                @endphp
                                <li
                                    wire:key="item-{{ $item->id }}"
                                    wire:sort:item="{{ $item->id }}"
                                    data-reorder-id="{{ $item->id }}"
                                    data-reorder-label="{{ $item->exercise()->name }}"
                                    :class="grabbed === '{{ $item->id }}' && 'relative z-10 scale-[1.01] bg-surface-2 shadow-float'"
                                    @class([
                                        'flex gap-2 bg-surface px-2 py-3 transition-[scale,box-shadow] duration-200 ease-fluid sm:gap-3 sm:px-3',
                                        'shadow-[inset_2px_0_0_var(--color-red-500)]' => $avoid,
                                    ])
                                    data-test="workout-item"
                                >
                                    <div class="flex flex-col items-center gap-1 pt-0.5">
                                        @can('update', $program)
                                            <x-aco.reorder-handle :label="$item->exercise()->name" />
                                        @endcan
                                        <span class="text-2xs font-medium tabular-nums text-ink-subtle">{{ $loop->iteration }}</span>
                                    </div>

                                    <livewire:pages::programs.workout-item :item="$item" :conflicts="$conflicts" wire:key="item-body-{{ $item->id }}-{{ md5(json_encode($conflicts)) }}" />

                                    @can('update', $program)
                                        <x-aco.icon-button
                                            icon="x-mark"
                                            :label="__('Remove :name', ['name' => $item->exercise()->name])"
                                            wire:click="removeItem({{ $item->id }})"
                                            class="shrink-0"
                                        />
                                    @endcan
                                </li>
                            @endforeach
                        </x-aco.reorder-list>
                    @endif
                </x-aco.section>
            </div>

            @if ($this->items->isNotEmpty())
                <x-aco.section :title="__('Muscle activation')" :description="__('Areas this workout trains, by number of exercises.')" class="lg:sticky lg:top-6">
                    <x-workout.activation-map :activation="$this->activation" />
                </x-aco.section>
            @endif
        </div>
    </x-client.with-summary>

    @can('update', $program)
        <livewire:exercise-picker :lineup="$this->lineup" :client-ulid="$client->ulid" :workout-title="$workout->title()" wire:key="exercise-picker" />
    @endcan

    @include('pages.workouts.form-modal')

    <x-aco.dialog name="confirm-conflict" :title="__(':name has a restriction', ['name' => $client->name])" size="sm">
        @if ($this->pendingExercise)
            <p class="text-sm text-ink-muted">
                {{ __(':exercise works :targets, marked as "avoid". Add it anyway?', [
                    'exercise' => $this->pendingExercise->name,
                    'targets' => app(App\Services\RestrictionChecker::class)->conflicts($this->pendingExercise, $this->restrictions)->pluck('target_name')->implode(', '),
                ]) }}
            </p>
        @endif

        <x-aco.form-actions>
            <flux:modal.close>
                <flux:button variant="filled" wire:click="$set('pendingKey', null)">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button variant="danger" wire:click="confirmPending" data-test="confirm-conflict">{{ __('Add anyway') }}</flux:button>
        </x-aco.form-actions>
    </x-aco.dialog>
</x-aco.page>
