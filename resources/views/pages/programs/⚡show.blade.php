<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\MoveWorkoutItem;
use App\Actions\Programs\RenewProgram;
use App\Data\CatalogExercise;
use App\Enums\RestrictionSeverity;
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
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public Student $student;

    #[Locked]
    public Program $program;

    #[Url(as: 'treino', except: null)]
    public ?int $workoutId = null;

    public string $query = '';

    /** Exercise waiting for confirmation because it hits an "avoid" restriction. */
    public ?string $pendingKey = null;

    public string $workoutName = '';

    public string $name = '';

    public string $startsOn = '';

    public string $endsOn = '';

    public function mount(Student $student, Program $program): void
    {
        abort_unless($program->student_id === $student->id, 404);
        Gate::authorize('view', $program);

        $this->student = $student;
        $this->program = $program;

        if (! $program->workouts()->whereKey($this->workoutId)->exists()) {
            $this->workoutId = $program->workouts()->value('id');
        }

        $this->workoutName = (string) $this->workout?->name;
    }

    #[Computed]
    public function workouts(): Collection
    {
        return $this->program->workouts()->get();
    }

    #[Computed]
    public function workout(): ?Workout
    {
        return $this->workouts->firstWhere('id', $this->workoutId);
    }

    #[Computed]
    public function items(): Collection
    {
        return $this->workout?->items()->get() ?? collect();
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

    public function selectWorkout(): void
    {
        $this->workoutName = (string) $this->workout?->name;
        $this->reset('query', 'pendingKey');
    }

    public function updatedWorkoutId(): void
    {
        $this->selectWorkout();
    }

    public function addExercise(string $key, AddWorkoutItem $addItem): void
    {
        Gate::authorize('update', $this->program);
        abort_if($this->workout === null, 404);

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
        abort_if($this->workout === null, 404);

        $move->handle($this->workout, $itemId, $position);

        unset($this->items);
    }

    public function removeItem(int $itemId): void
    {
        Gate::authorize('update', $this->program);

        $this->workout?->items()->whereKey($itemId)->delete();

        unset($this->items);
    }

    public function addWorkout(AddWorkout $addWorkout): void
    {
        Gate::authorize('update', $this->program);

        $this->workoutId = $addWorkout->handle($this->program)->id;
        unset($this->workouts, $this->workout, $this->items);
        $this->selectWorkout();
    }

    public function saveWorkoutName(): void
    {
        Gate::authorize('update', $this->program);
        $this->validate(['workoutName' => ['nullable', 'string', 'max:60']]);

        $this->workout?->update(['name' => blank($this->workoutName) ? null : $this->workoutName]);

        unset($this->workouts, $this->workout);
    }

    public function deleteWorkout(): void
    {
        Gate::authorize('update', $this->program);

        if ($this->workouts->count() <= 1) {
            Flux::toast(variant: 'warning', text: __('A program needs at least one workout.'));

            return;
        }

        $this->workout?->delete();
        unset($this->workouts, $this->workout, $this->items);
        $this->workoutId = $this->workouts->first()?->id;
        $this->selectWorkout();
    }

    public function editProgram(): void
    {
        Gate::authorize('update', $this->program);

        $this->name = $this->program->name;
        $this->startsOn = $this->program->starts_on->toDateString();
        $this->endsOn = $this->program->ends_on->toDateString();
        $this->resetValidation();

        Flux::modal('edit-program')->show();
    }

    public function saveProgram(): void
    {
        Gate::authorize('update', $this->program);

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'startsOn' => ['required', 'date'],
            'endsOn' => ['required', 'date', 'after_or_equal:startsOn'],
        ]);

        $this->program->update([
            'name' => $this->name,
            'starts_on' => $this->startsOn,
            'ends_on' => $this->endsOn,
            // Explicit dates replace a day count, so renewals copy the span actually chosen.
            'duration_days' => null,
        ]);

        Flux::modal('edit-program')->close();
        Flux::toast(variant: 'success', text: __('Program updated.'));
    }

    public function renew(RenewProgram $renew): void
    {
        Gate::authorize('update', $this->program);

        $renewal = $renew->handle($this->program);

        Flux::toast(variant: 'success', text: __('Program renewed from :date.', ['date' => $renewal->starts_on->format('d/m/Y')]));

        $this->redirectRoute('programs.show', ['student' => $this->student, 'program' => $renewal], navigate: true);
    }

    public function deleteProgram(): void
    {
        Gate::authorize('delete', $this->program);

        $this->program->delete();

        Flux::toast(variant: 'success', text: __('Program deleted.'));

        $this->redirectRoute('students.show', $this->student, navigate: true);
    }

    public function render()
    {
        return $this->view()->title($this->program->name.' · '.$this->student->name);
    }
}; ?>

@php($status = $program->status())

<section class="w-full max-w-3xl space-y-6">
    <div class="space-y-1">
        <flux:link :href="route('students.show', $student)" wire:navigate class="text-sm">← {{ $student->name }}</flux:link>

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <flux:heading size="xl" level="1">{{ $program->name }}</flux:heading>
                    <flux:badge size="sm" :color="$status->color()" data-test="program-status">{{ $status->label() }}</flux:badge>
                </div>
                <flux:text>
                    {{ $program->starts_on->format('d/m/Y') }} – {{ $program->ends_on->format('d/m/Y') }}
                    @if (in_array($status, [App\Enums\ProgramStatus::Active, App\Enums\ProgramStatus::Expiring], true))
                        · {{ trans_choice(':count day left|:count days left', $program->daysLeft()) }}
                    @endif
                </flux:text>
            </div>

            @can('update', $program)
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" icon="arrow-path" wire:click="renew" wire:confirm="{{ __('Create a copy of this program for the next period?') }}" data-test="program-renew">{{ __('Renew') }}</flux:button>
                    <flux:button size="sm" icon="pencil" wire:click="editProgram" :aria-label="__('Edit program')" />
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteProgram" wire:confirm="{{ __('Delete this program and its workouts?') }}" :aria-label="__('Delete program')" />
                </div>
            @endcan
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <x-lab.segmented-control
            wire:model.live="workoutId"
            :label="__('Workouts')"
            :options="$this->workouts->mapWithKeys(fn ($workout) => [$workout->id => $workout->label.($workout->name ? ' · '.$workout->name : '')])->all()"
            wire:key="workout-tabs-{{ $this->workouts->pluck('id')->implode('-') }}"
        />
        @can('update', $program)
            <flux:button size="sm" variant="ghost" icon="plus" wire:click="addWorkout" data-test="workout-add">{{ __('Workout') }}</flux:button>
            @if ($this->workout)
                <flux:button size="sm" icon="check-circle" :href="route('sessions.create', ['student' => $student, 'treino' => $this->workout->id])" wire:navigate class="ms-auto" data-test="workout-log">{{ __('Log workout :label', ['label' => $this->workout->label]) }}</flux:button>
            @endif
        @endcan
    </div>

    @if ($this->workout)
        @can('update', $program)
            <div class="flex flex-wrap items-end gap-2">
                <flux:input wire:model="workoutName" wire:keydown.enter="saveWorkoutName" wire:blur="saveWorkoutName" :label="__('Workout :label name', ['label' => $this->workout->label])" :placeholder="__('e.g., Upper body')" class="max-w-xs" maxlength="60" />
                @if ($this->workouts->count() > 1)
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteWorkout" wire:confirm="{{ __('Delete workout :label?', ['label' => $this->workout->label]) }}">{{ __('Delete workout') }}</flux:button>
                @endif
            </div>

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
                <flux:heading>{{ __('No exercises in workout :label yet.', ['label' => $this->workout->label]) }}</flux:heading>
                <flux:text class="mt-1">{{ __('Search above. Exercises that hit a restriction of :name are flagged.', ['name' => $student->name]) }}</flux:text>
            </div>
        @else
            <x-lab.reorder-list handler="moveItem" :label="__('Exercises of workout :label', ['label' => $this->workout->label])">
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
    @endif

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

    <flux:modal name="edit-program" focusable class="max-w-lg">
        <form wire:submit="saveProgram" class="space-y-6">
            <flux:heading size="lg">{{ __('Edit program') }}</flux:heading>
            <flux:input wire:model="name" :label="__('Name')" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="startsOn" :label="__('Starts on')" type="date" required />
                <flux:input wire:model="endsOn" :label="__('Ends on')" type="date" required />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
