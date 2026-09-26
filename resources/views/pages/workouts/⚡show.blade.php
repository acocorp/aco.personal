<?php

use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\MoveWorkoutItem;
use App\Data\CatalogExercise;
use App\Enums\RestrictionSeverity;
use App\Livewire\Concerns\ManagesWorkoutForm;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentRestriction;
use App\Models\Workout;
use App\Models\WorkoutItem;
use App\Services\ExerciseCatalog;
use App\Services\RestrictionChecker;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One workout of a phase: its exercises, searched in gym jargon, flagged when
 * they hit a student restriction, reordered by drag or keyboard.
 */
new class extends Component {
    use ManagesWorkoutForm;

    #[Locked]
    public Student $student;

    #[Locked]
    public Program $program;

    #[Locked]
    public Workout $workout;

    public string $query = '';

    /** Exercise waiting for confirmation because it hits an "avoid" restriction. */
    public ?string $pendingKey = null;

    public function mount(Student $student, Program $program, Workout $workout): void
    {
        abort_unless($program->student_id === $student->id && $workout->program_id === $program->id, 404);
        Gate::authorize('view', $program);

        $this->student = $student;
        $this->program = $program;
        $this->workout = $workout;
    }

    /**
     * @return Collection<int, WorkoutItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->workout->items()->get();
    }

    /**
     * @return Collection<int, StudentRestriction>
     */
    #[Computed]
    public function restrictions(): Collection
    {
        return $this->student->restrictions()->get();
    }

    /**
     * @return Collection<int, array{exercise: CatalogExercise, conflicts: Collection<int, StudentRestriction>}>
     */
    #[Computed]
    public function results(): Collection
    {
        if (mb_strlen(trim($this->query)) < 2) {
            return collect();
        }

        return app(ExerciseCatalog::class)->search($this->query, limit: 12)
            ->map(fn (CatalogExercise $exercise) => [
                'exercise' => $exercise,
                'conflicts' => app(RestrictionChecker::class)->conflicts($exercise, $this->restrictions),
            ]);
    }

    #[Computed]
    public function pendingExercise(): ?CatalogExercise
    {
        return $this->pendingKey ? app(ExerciseCatalog::class)->find($this->pendingKey) : null;
    }

    /**
     * Conflicts of one item, shaped for the item component.
     *
     * @return list<array{name: string, severity: string, label: string, primary: bool}>
     */
    public function conflictsFor(WorkoutItem $item): array
    {
        $checker = app(RestrictionChecker::class);
        $exercise = $item->exercise();

        return $checker->conflicts($exercise, $this->restrictions)
            ->map(fn (StudentRestriction $restriction) => [
                'name' => $restriction->target_name,
                'severity' => $restriction->severity->value,
                'label' => $restriction->severity->label(),
                'primary' => $checker->hitsPrimary($exercise, $restriction),
            ])
            ->all();
    }

    public function addExercise(string $key, AddWorkoutItem $addItem): void
    {
        Gate::authorize('update', $this->program);

        $exercise = app(ExerciseCatalog::class)->find($key);
        abort_if($exercise === null, 404);

        $avoid = app(RestrictionChecker::class)->conflicts($exercise, $this->restrictions)
            ->contains(fn (StudentRestriction $restriction) => $restriction->severity === RestrictionSeverity::Avoid);

        if ($avoid && $this->pendingKey !== $key) {
            $this->pendingKey = $key;
            Flux::modal('confirm-conflict')->show();

            return;
        }

        $addItem->handle($this->workout, $exercise);

        $this->reset('query', 'pendingKey');
        Flux::modal('confirm-conflict')->close();
        unset($this->items);
    }

    public function confirmPending(AddWorkoutItem $addItem): void
    {
        if ($this->pendingKey !== null) {
            $this->addExercise($this->pendingKey, $addItem);
        }
    }

    public function moveItem(int $itemId, int $position, MoveWorkoutItem $move): void
    {
        Gate::authorize('update', $this->program);

        $move->handle($this->workout, $itemId, $position);

        unset($this->items);
    }

    public function removeItem(int $itemId): void
    {
        Gate::authorize('update', $this->program);

        $this->workout->items()->whereKey($itemId)->delete();

        unset($this->items);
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

        $this->redirectRoute('programs.show', ['student' => $this->student, 'program' => $this->program], navigate: true);
    }

    public function render()
    {
        return $this->view()->title($this->workout->title().' · '.$this->student->name);
    }
}; ?>

<x-student.with-summary :student="$student" :program="$program">
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:breadcrumbs>
                <flux:breadcrumbs.item :href="route('students.show', $student)" wire:navigate>{{ $student->name }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item :href="route('programs.show', ['student' => $student, 'program' => $program])" wire:navigate>{{ $program->name }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ $workout->title() }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>

            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading size="xl" level="1">{{ $workout->title() }}</flux:heading>
                        <flux:badge size="sm" :color="$workout->weekday ? 'zinc' : null" data-test="workout-day">{{ $workout->weekday?->label() ?? __('Any day') }}</flux:badge>
                    </div>
                    <flux:text>{{ trans_choice(':count exercise|:count exercises', $this->items->count()) }} · {{ __('Program :name', ['name' => $program->name]) }}</flux:text>
                </div>

                @can('update', $program)
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" icon="check-circle" :href="route('sessions.create', ['student' => $student, 'treino' => $workout->id])" wire:navigate data-test="workout-log">{{ __('Log workout') }}</flux:button>
                        <flux:button size="sm" icon="pencil" wire:click="editWorkout" :aria-label="__('Edit name and day')" data-test="workout-edit" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteWorkout" wire:confirm="{{ __('Delete :name and its exercises?', ['name' => $workout->title()]) }}" :aria-label="__('Delete workout')" />
                    </div>
                @endcan
            </div>
        </div>

        @can('update', $program)
            <x-lab.combobox wire:model.live.debounce.250ms="query" handler="addExercise" :label="__('Add exercise')" :placeholder="__('e.g., puxada, agachamento, cadeira extensora')">
                @foreach ($this->results as $index => $result)
                    @php($exercise = $result['exercise'])
                    <li
                        role="option"
                        id="option-{{ md5($exercise->key()) }}"
                        data-value="{{ $exercise->key() }}"
                        wire:key="option-{{ $exercise->key() }}"
                        x-on:pointermove="onPointerMove($event, {{ $index }})"
                        x-on:mousedown.prevent
                        x-on:click="choose($el)"
                        :aria-selected="active === {{ $index }}"
                        class="relative flex h-14 cursor-default items-center justify-between gap-3 rounded-lg px-2.5 select-none"
                        data-test="exercise-option"
                    >
                        <span class="flex min-w-0 items-center gap-2.5">
                            <x-exercise.thumb :exercise="$exercise" size="sm" :interactive="false" />
                            <span class="min-w-0">
                                <span class="block truncate text-sm text-zinc-900 dark:text-zinc-100">{{ $exercise->name }}</span>
                                <span class="block truncate text-xs text-zinc-500">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}</span>
                            </span>
                        </span>
                        @if ($result['conflicts']->isNotEmpty())
                            <flux:badge size="sm" icon="exclamation-triangle" :color="$result['conflicts']->contains('severity', App\Enums\RestrictionSeverity::Avoid) ? 'red' : 'amber'">
                                {{ $result['conflicts']->pluck('target_name')->implode(', ') }}
                            </flux:badge>
                        @endif
                    </li>
                @endforeach
                @if (mb_strlen(trim($query)) >= 2 && $this->results->isEmpty())
                    <li class="px-3 py-4 text-sm text-zinc-500">{{ __('No exercise found. Try another name or create it in Exercises.') }}</li>
                @endif
            </x-lab.combobox>
        @endcan

        @if ($this->items->isEmpty())
            <div class="rounded-lg border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700" data-test="workout-empty">
                <flux:heading>{{ __('No exercises in :name yet.', ['name' => $workout->title()]) }}</flux:heading>
                <flux:text class="mt-1">{{ __('Search above. Exercises that hit a restriction of :name are flagged.', ['name' => $student->name]) }}</flux:text>
            </div>
        @else
            <x-lab.reorder-list handler="moveItem" :label="__('Exercises of :name', ['name' => $workout->title()])">
                @foreach ($this->items as $item)
                    @php($conflicts = $this->conflictsFor($item))
                    <li
                        wire:key="item-{{ $item->id }}"
                        wire:sort:item="{{ $item->id }}"
                        data-reorder-id="{{ $item->id }}"
                        data-reorder-label="{{ $item->exercise()->name }}"
                        :class="grabbed === '{{ $item->id }}' && 'scale-[1.02] shadow-lg'"
                        @class([
                            'flex gap-3 rounded-xl border bg-white p-3 transition-[scale,box-shadow] duration-200 ease-lab dark:bg-zinc-900',
                            'border-red-300 dark:border-red-900' => collect($conflicts)->contains('severity', 'avoid'),
                            'border-zinc-200 dark:border-zinc-700' => ! collect($conflicts)->contains('severity', 'avoid'),
                        ])
                        data-test="workout-item"
                    >
                        @can('update', $program)
                            <x-lab.reorder-handle :label="$item->exercise()->name" class="mt-0.5" />
                        @endcan

                        <livewire:pages::programs.workout-item :item="$item" :conflicts="$conflicts" wire:key="item-body-{{ $item->id }}-{{ md5(json_encode($conflicts)) }}" />

                        @can('update', $program)
                            <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="removeItem({{ $item->id }})" :aria-label="__('Remove :name', ['name' => $item->exercise()->name])" />
                        @endcan
                    </li>
                @endforeach
            </x-lab.reorder-list>
        @endif

        @include('pages.workouts.form-modal')

        <flux:modal name="confirm-conflict" focusable class="max-w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __(':name has a restriction', ['name' => $student->name]) }}</flux:heading>
                    <flux:subheading>
                        @if ($this->pendingExercise)
                            {{ __(':exercise works :targets, marked as "avoid". Add it anyway?', [
                                'exercise' => $this->pendingExercise->name,
                                'targets' => app(App\Services\RestrictionChecker::class)->conflicts($this->pendingExercise, $this->restrictions)->pluck('target_name')->implode(', '),
                            ]) }}
                        @endif
                    </flux:subheading>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="filled" wire:click="$set('pendingKey', null)">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="confirmPending" data-test="confirm-conflict">{{ __('Add anyway') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </section>
</x-student.with-summary>
