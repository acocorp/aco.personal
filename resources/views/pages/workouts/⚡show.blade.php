<?php

use App\Actions\Exercises\SummarizeExerciseUsage;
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
use App\Services\KronoGymApi;
use App\Services\RestrictionChecker;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The workout builder: the workout's exercises on the left, reordered by drag or
 * keyboard and set up in place; the exercise library on the right, searched in gym
 * jargon or by muscle group, each result flagged when it hits a student restriction
 * and added with one click (the search stays, to add the next one).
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

    /** A muscle group from the gym API, to browse the library without typing. */
    public string $group = '';

    /** Results shown in the library. */
    public const RESULTS = 20;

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
     * Library results: the search or the picked group; with neither, the exercises
     * the team uses the most. Each one with the student's restrictions it hits.
     *
     * @return Collection<int, array{exercise: CatalogExercise, conflicts: Collection<int, StudentRestriction>}>
     */
    #[Computed]
    public function results(): Collection
    {
        $catalog = app(ExerciseCatalog::class);
        $searching = mb_strlen(trim($this->query)) >= 2;
        $group = $this->groups->has($this->group) ? $this->group : null;

        $exercises = $searching || $group
            ? $catalog->search($searching ? $this->query : '', muscleGroup: $group, limit: self::RESULTS)
            : $this->mostUsed();

        return $exercises->map(fn (CatalogExercise $exercise) => [
            'exercise' => $exercise,
            'conflicts' => app(RestrictionChecker::class)->conflicts($exercise, $this->restrictions),
        ]);
    }

    /**
     * Muscle groups for the library pills, keyed by slug.
     *
     * @return Collection<string, string>
     */
    #[Computed]
    public function groups(): Collection
    {
        return app(KronoGymApi::class)->muscleGroups();
    }

    /**
     * How many times each exercise is already in this workout, by key.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function inWorkout(): array
    {
        return $this->items->countBy('exercise_key')->all();
    }

    /**
     * @return Collection<int, CatalogExercise>
     */
    private function mostUsed(): Collection
    {
        $catalog = app(ExerciseCatalog::class);

        return app(SummarizeExerciseUsage::class)->handle()
            ->sortByDesc('uses')
            ->keys()
            ->map(fn (string $key) => $catalog->find($key))
            ->filter()
            ->take(10)
            ->values();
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

        // The search stays, so the next exercise is one click away.
        $this->reset('pendingKey');
        Flux::modal('confirm-conflict')->close();
        unset($this->items, $this->inWorkout);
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

        unset($this->items, $this->inWorkout);
    }

    public function removeItem(int $itemId): void
    {
        Gate::authorize('update', $this->program);

        $this->workout->items()->whereKey($itemId)->delete();

        unset($this->items, $this->inWorkout);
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

@php
    $searching = mb_strlen(trim($query)) >= 2 || $group !== '';
    $inWorkout = $this->inWorkout;
@endphp

<x-kronofit.page :title="$workout->title()">
    <x-slot:context>
        <flux:link :href="route('students.show', $student)" wire:navigate variant="subtle" class="truncate text-sm">{{ $student->name }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('programs.show', ['student' => $student, 'program' => $program])" wire:navigate variant="subtle" class="truncate text-sm">{{ $program->name }}</flux:link>
    </x-slot:context>

    <x-slot:badges>
        <x-kronofit.badge :tone="$workout->weekday ? 'solid' : 'neutral'" data-test="workout-day">{{ $workout->weekday?->label() ?? __('Any day') }}</x-kronofit.badge>
    </x-slot:badges>

    <x-slot:meta>
        {{ trans_choice(':count exercise|:count exercises', $this->items->count()) }} · {{ __('Program :name', ['name' => $program->name]) }}
    </x-slot:meta>

    <x-slot:actions>
        <flux:button size="sm" icon="user" x-on:click="$dispatch('kf-side-panel', 'student-summary')" data-test="open-student-summary">{{ __('Student details') }}</flux:button>
        @can('update', $program)
            <flux:button size="sm" icon="clipboard-document-check" :href="route('sessions.create', ['student' => $student, 'treino' => $workout->id])" wire:navigate data-test="workout-log">{{ __('Log workout') }}</flux:button>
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
        @endcan
    </x-slot:actions>

    <x-student.with-summary :student="$student" :program="$program" :docked="false">
        <div @class(['grid items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_22rem]' => auth()->user()->can('update', $program)])>
            <x-kronofit.section :title="__('Exercises')" :count="$this->items->count() ?: null">
                @can('update', $program)
                    <x-slot:actions>
                        <flux:button size="sm" icon="plus" class="lg:hidden" x-on:click="$dispatch('kf-side-panel', 'exercise-library')">{{ __('Add exercise') }}</flux:button>
                    </x-slot:actions>
                @endcan

                @if ($this->items->isEmpty())
                    <x-kronofit.empty-state icon="queue-list" :title="__('No exercises in :name yet.', ['name' => $workout->title()])" :description="__('Search above. Exercises that hit a restriction of :name are flagged.', ['name' => $student->name])" data-test="workout-empty" />
                @else
                    <x-kronofit.reorder-list handler="moveItem" :label="__('Exercises of :name', ['name' => $workout->title()])">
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
                                        <x-kronofit.reorder-handle :label="$item->exercise()->name" />
                                    @endcan
                                    <span class="text-2xs font-medium tabular-nums text-ink-subtle">{{ $loop->iteration }}</span>
                                </div>

                                <livewire:pages::programs.workout-item :item="$item" :conflicts="$conflicts" wire:key="item-body-{{ $item->id }}-{{ md5(json_encode($conflicts)) }}" />

                                @can('update', $program)
                                    <x-kronofit.icon-button
                                        icon="x-mark"
                                        :label="__('Remove :name', ['name' => $item->exercise()->name])"
                                        wire:click="removeItem({{ $item->id }})"
                                        class="shrink-0"
                                    />
                                @endcan
                            </li>
                        @endforeach
                    </x-kronofit.reorder-list>
                @endif
            </x-kronofit.section>

            @can('update', $program)
                <x-kronofit.side-panel name="exercise-library" :label="__('Add exercise')" class="lg:rounded-lg lg:border lg:border-line lg:bg-surface">
                    <div class="space-y-3 p-4">
                        <div class="eyebrow max-lg:hidden">{{ __('Add exercise') }}</div>

                        <x-kronofit.search
                            wire:model.live.debounce.250ms="query"
                            size="sm"
                            :placeholder="__('e.g., puxada, agachamento, cadeira extensora')"
                            data-test="exercise-picker-search"
                        />

                        <div class="flex flex-wrap gap-1" role="group" aria-label="{{ __('Muscle group') }}">
                            @foreach (['' => __('All')] + $this->groups->all() as $slug => $label)
                                <x-kronofit.filter-chip :active="$group === (string) $slug" wire:click="$set('group', '{{ $slug }}')" class="h-6 px-2 text-xs">{{ $label }}</x-kronofit.filter-chip>
                            @endforeach
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="eyebrow">{{ $searching ? __('Results') : __('Most used by the team') }}</span>
                            <x-kronofit.loading target="query,group,addExercise" />
                        </div>

                        <ul class="-mx-2 space-y-0.5" aria-label="{{ __('Exercises') }}">
                            @forelse ($this->results as $result)
                                @php
                                    $exercise = $result['exercise'];
                                    $avoid = $result['conflicts']->contains('severity', App\Enums\RestrictionSeverity::Avoid);
                                    $times = $inWorkout[$exercise->key()] ?? 0;
                                @endphp
                                <li wire:key="option-{{ $exercise->key() }}" class="group/option relative flex items-center gap-2.5 rounded-md px-2 py-1.5 transition-colors hover:bg-hover" data-test="exercise-option">
                                    <x-exercise.thumb :exercise="$exercise" size="sm" class="z-10" />
                                    <button
                                        type="button"
                                        wire:click="addExercise('{{ $exercise->key() }}')"
                                        class="min-w-0 flex-1 text-start after:absolute after:inset-0 focus-visible:outline-none"
                                        aria-label="{{ __('Add :name', ['name' => $exercise->name]) }}"
                                    >
                                        <span class="block truncate text-[13px] font-medium text-ink">{{ $exercise->name }}</span>
                                        <span class="block truncate text-xs text-ink-subtle">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}</span>
                                    </button>
                                    @if ($result['conflicts']->isNotEmpty())
                                        <x-kronofit.badge :tone="$avoid ? 'danger' : 'warning'" icon="exclamation-triangle" class="relative max-w-24" :title="$result['conflicts']->pluck('target_name')->implode(', ')">
                                            <span class="truncate">{{ $result['conflicts']->pluck('target_name')->implode(', ') }}</span>
                                        </x-kronofit.badge>
                                    @endif
                                    @if ($times)
                                        <x-kronofit.badge tone="success" icon="check" :title="__('Already in this workout')">{{ $times > 1 ? $times : '' }}<span class="sr-only">{{ __('Already in this workout') }}</span></x-kronofit.badge>
                                    @endif
                                    <flux:icon.plus variant="mini" class="size-4 shrink-0 text-ink-subtle group-hover/option:text-ink" />
                                </li>
                            @empty
                                <li class="px-2 py-4 text-sm text-ink-subtle">
                                    {{ $searching ? __('No exercise found. Try another name or create it in Exercises.') : __('Search, or pick a muscle group.') }}
                                </li>
                            @endforelse
                        </ul>
                    </div>
                </x-kronofit.side-panel>
            @endcan
        </div>
    </x-student.with-summary>

    @include('pages.workouts.form-modal')

    <x-kronofit.dialog name="confirm-conflict" :title="__(':name has a restriction', ['name' => $student->name])" size="sm">
        @if ($this->pendingExercise)
            <p class="text-sm text-ink-muted">
                {{ __(':exercise works :targets, marked as "avoid". Add it anyway?', [
                    'exercise' => $this->pendingExercise->name,
                    'targets' => app(App\Services\RestrictionChecker::class)->conflicts($this->pendingExercise, $this->restrictions)->pluck('target_name')->implode(', '),
                ]) }}
            </p>
        @endif

        <x-kronofit.form-actions>
            <flux:modal.close>
                <flux:button variant="filled" wire:click="$set('pendingKey', null)">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button variant="danger" wire:click="confirmPending" data-test="confirm-conflict">{{ __('Add anyway') }}</flux:button>
        </x-kronofit.form-actions>
    </x-kronofit.dialog>
</x-kronofit.page>
