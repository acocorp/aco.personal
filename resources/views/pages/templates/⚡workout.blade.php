<?php

use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\MoveWorkoutItem;
use App\Livewire\Concerns\BuildsWorkout;
use App\Livewire\Concerns\ManagesWorkoutForm;
use App\Models\ProgramTemplate;
use App\Models\Workout;
use App\Services\ExerciseCatalog;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * One workout of a program template, built like a student's workout: the exercises,
 * reordered and set up in place (the same item component), the areas they train
 * beside them, and the same exercise picker. There is no student here, so nothing
 * is flagged against restrictions; that happens once it is applied.
 */
new class extends Component {
    use BuildsWorkout, ManagesWorkoutForm;

    #[Locked]
    public ProgramTemplate $template;

    #[Locked]
    public Workout $workout;

    public function mount(ProgramTemplate $template, Workout $workout): void
    {
        abort_unless($workout->program_template_id === $template->id, 404);
        Gate::authorize('view', $template);

        $this->template = $template;
        $this->workout = $workout;
    }

    /**
     * The letter of this workout in the template's order.
     */
    #[Computed]
    public function letter(): string
    {
        return $this->template->letterOf($this->workout);
    }

    #[On('exercise-picked')]
    public function addExercise(string $key, AddWorkoutItem $addItem): void
    {
        Gate::authorize('update', $this->template);

        $exercise = app(ExerciseCatalog::class)->find($key);
        abort_if($exercise === null, 404);

        $addItem->handle($this->workout, $exercise);

        $this->template->touch();
        Flux::toast(variant: 'success', text: __(':name added to :workout.', ['name' => $exercise->name, 'workout' => $this->workout->title()]));
        $this->forgetItems();
    }

    public function moveItem(int $itemId, int $position, MoveWorkoutItem $move): void
    {
        Gate::authorize('update', $this->template);

        $move->handle($this->workout, $itemId, $position);

        $this->template->touch();
        $this->forgetItems();
    }

    public function removeItem(int $itemId): void
    {
        Gate::authorize('update', $this->template);

        $this->workout->items()->whereKey($itemId)->delete();

        $this->template->touch();
        $this->forgetItems();
    }

    public function editWorkout(): void
    {
        Gate::authorize('update', $this->template);

        $this->openWorkoutForm($this->workout);
    }

    public function saveWorkout(): void
    {
        Gate::authorize('update', $this->template);

        $this->workout->update($this->validatedWorkout());

        $this->template->touch();
        Flux::modal('workout-form')->close();
        Flux::toast(variant: 'success', text: __('Workout saved.'));
    }

    public function deleteWorkout(): void
    {
        Gate::authorize('update', $this->template);

        $this->workout->delete();

        $this->template->touch();
        Flux::toast(variant: 'success', text: __('Workout deleted.'));

        $this->redirectRoute('templates.show', $this->template, navigate: true);
    }

    public function render()
    {
        return $this->view()->title($this->workout->title().' · '.$this->template->name);
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $template);
@endphp

<x-kronofit.page :title="$this->letter.' · '.$workout->title()">
    <x-slot:context>
        <flux:link :href="route('templates.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Schedules') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('templates.show', $template)" wire:navigate variant="subtle" class="truncate text-sm">{{ $template->name }}</flux:link>
    </x-slot:context>

    <x-slot:meta>
        <x-kronofit.meta class="tabular-nums" :items="[
            trans_choice(':count exercise|:count exercises', $this->items->count()),
            $workout->weekday?->label() ?? __('Any day'),
        ]" />
    </x-slot:meta>

    <x-slot:actions>
        <livewire:pages::templates.share-link :workout="$workout" wire:key="share-workout-{{ $workout->id }}" />
        @if ($canEdit)
            <flux:dropdown align="end">
                <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions')" />
                <flux:menu>
                    <flux:menu.item icon="pencil" wire:click="editWorkout" data-test="workout-edit">{{ __('Edit name and day') }}</flux:menu.item>
                    <flux:menu.separator />
                    <flux:menu.item
                        icon="trash"
                        variant="danger"
                        wire:click="deleteWorkout"
                        wire:kf-confirm="{{ __('Delete :name and its exercises?', ['name' => $workout->title()]) }}"
                        data-confirm-label="{{ __('Delete') }}"
                    >{{ __('Delete workout') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @endif
    </x-slot:actions>

    <div @class(['grid items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_20rem]' => $this->items->isNotEmpty()])>
        <div class="min-w-0 space-y-8">
            <x-kronofit.section :title="__('Exercises')" :count="$this->items->count() ?: null">
                @if ($canEdit && $this->items->isNotEmpty())
                    <x-slot:actions>
                        <flux:button size="sm" variant="primary" icon="plus" x-on:click="Livewire.dispatch('open-exercise-picker')" data-test="open-exercise-picker">{{ __('Add exercise') }}</flux:button>
                    </x-slot:actions>
                @endif

                @if ($this->items->isNotEmpty() && ! $canEdit)
                    <x-workout.exercise-list :items="$this->items" interactive />
                @elseif ($this->items->isEmpty())
                    <x-kronofit.empty-state
                        icon="queue-list"
                        :title="__('No exercises in :name yet.', ['name' => $workout->title()])"
                        :description="$canEdit ? __('Pick them in the catalog, with every filter of Exercises. The activation map fills in as you add them.') : null"
                        data-test="workout-empty"
                    >
                        @if ($canEdit)
                            <x-slot:actions>
                                <flux:button size="sm" variant="primary" icon="plus" x-on:click="Livewire.dispatch('open-exercise-picker')" data-test="open-exercise-picker">{{ __('Add exercise') }}</flux:button>
                            </x-slot:actions>
                        @endif
                    </x-kronofit.empty-state>
                @else
                    <x-kronofit.reorder-list handler="moveItem" :label="__('Exercises of :name', ['name' => $workout->title()])">
                        @foreach ($this->items as $item)
                            <li
                                wire:key="item-{{ $item->id }}"
                                wire:sort:item="{{ $item->id }}"
                                data-reorder-id="{{ $item->id }}"
                                data-reorder-label="{{ $item->exercise()->name }}"
                                :class="grabbed === '{{ $item->id }}' && 'relative z-10 scale-[1.01] bg-surface-2 shadow-float'"
                                class="flex gap-2 bg-surface px-2 py-3 transition-[scale,box-shadow] duration-200 ease-fluid sm:gap-3 sm:px-3"
                                data-test="workout-item"
                            >
                                <div class="flex flex-col items-center gap-1 pt-0.5">
                                    @if ($canEdit)
                                        <x-kronofit.reorder-handle :label="$item->exercise()->name" />
                                    @endif
                                    <span class="text-2xs font-medium tabular-nums text-ink-subtle">{{ $loop->iteration }}</span>
                                </div>

                                <livewire:pages::programs.workout-item :item="$item" wire:key="item-body-{{ $item->id }}" />

                                @if ($canEdit)
                                    <x-kronofit.icon-button
                                        icon="x-mark"
                                        :label="__('Remove :name', ['name' => $item->exercise()->name])"
                                        wire:click="removeItem({{ $item->id }})"
                                        class="shrink-0"
                                    />
                                @endif
                            </li>
                        @endforeach
                    </x-kronofit.reorder-list>
                @endif
            </x-kronofit.section>
        </div>

        @if ($this->items->isNotEmpty())
            <x-kronofit.section :title="__('Muscle activation')" :description="__('Areas this workout trains, by number of exercises.')" class="lg:sticky lg:top-6">
                <x-workout.activation-map :activation="$this->activation" />
            </x-kronofit.section>
        @endif
    </div>

    @include('pages.workouts.form-modal')

    @if ($canEdit)
        <livewire:exercise-picker :in-workout="$this->inWorkout" :workout-title="$this->letter.' · '.$workout->title()" wire:key="exercise-picker" />
    @endif
</x-kronofit.page>
