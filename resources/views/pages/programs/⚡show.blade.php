<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\RenewProgram;
use App\Livewire\Concerns\ManagesWorkoutForm;
use App\Models\Program;
use App\Models\Student;
use App\Models\Workout;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A phase: its dates and its workouts, listed top to bottom with the day each one
 * is planned for. Opening a workout leads to its exercises.
 */
new class extends Component {
    use ManagesWorkoutForm;

    #[Locked]
    public Student $student;

    #[Locked]
    public Program $program;

    public string $name = '';

    public string $startsOn = '';

    public string $endsOn = '';

    public function mount(Student $student, Program $program): void
    {
        abort_unless($program->student_id === $student->id, 404);
        Gate::authorize('view', $program);

        $this->student = $student;
        $this->program = $program;
    }

    /**
     * @return Collection<int, Workout>
     */
    #[Computed]
    public function workouts(): Collection
    {
        return $this->program->workouts()->withCount('items')->with('items')->get();
    }

    public function createWorkout(): void
    {
        Gate::authorize('update', $this->program);

        $this->openWorkoutForm();
    }

    public function editWorkout(int $workoutId): void
    {
        Gate::authorize('update', $this->program);

        $this->openWorkoutForm($this->program->workouts()->findOrFail($workoutId));
    }

    public function saveWorkout(AddWorkout $addWorkout): void
    {
        Gate::authorize('update', $this->program);

        $data = $this->validatedWorkout();

        if ($this->editingWorkoutId) {
            $this->program->workouts()->findOrFail($this->editingWorkoutId)->update($data);
            Flux::toast(variant: 'success', text: __('Workout saved.'));
        } else {
            $addWorkout->handle($this->program, $data['name'], $data['weekday']);
            Flux::toast(variant: 'success', text: __('Workout added. Open it to add the exercises.'));
        }

        Flux::modal('workout-form')->close();
        unset($this->workouts);
    }

    public function deleteWorkout(int $workoutId): void
    {
        Gate::authorize('update', $this->program);

        $this->program->workouts()->findOrFail($workoutId)->delete();

        Flux::toast(variant: 'success', text: __('Workout deleted.'));
        unset($this->workouts);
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

<x-student.with-summary :student="$student" :program="$program">
    <section class="space-y-6">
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

        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <flux:heading size="lg">{{ __('Workouts') }}</flux:heading>
                <flux:text>{{ __('Open a workout to add its exercises.') }}</flux:text>
            </div>
            @if ($this->workouts->isNotEmpty())
                @can('update', $program)
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" icon="check-circle" :href="route('sessions.create', $student)" wire:navigate>{{ __('Log workout') }}</flux:button>
                        <flux:button size="sm" variant="primary" icon="plus" wire:click="createWorkout" data-test="workout-add">{{ __('Add workout') }}</flux:button>
                    </div>
                @endcan
            @endif
        </div>

        @if ($this->workouts->isEmpty())
            <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700" data-test="phase-empty">
                <flux:heading>{{ __('This phase has no workouts yet.') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Add one workout for each training day, like "Upper body" on Monday and "Legs" on Wednesday.') }}</flux:text>
                @can('update', $program)
                    <flux:button variant="primary" icon="plus" wire:click="createWorkout" class="mt-5" data-test="workout-add-first">{{ __('Add workout') }}</flux:button>
                @endcan
            </div>
        @else
            <ul class="space-y-2" data-test="phase-workouts">
                @foreach ($this->workouts as $workout)
                    <li
                        wire:key="workout-{{ $workout->id }}"
                        class="flex items-center gap-1 rounded-xl border border-zinc-200 bg-white p-2 transition hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600"
                        data-test="phase-workout"
                    >
                        <a href="{{ route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout]) }}" wire:navigate class="flex min-w-0 flex-1 items-center gap-3 rounded-lg p-1">
                            <span @class([
                                'grid size-12 shrink-0 place-items-center rounded-lg text-xs font-semibold uppercase',
                                'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $workout->weekday,
                                'bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400' => ! $workout->weekday,
                            ])>{{ $workout->weekday?->short() ?? __('Free') }}</span>

                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{ $workout->title() }}</span>
                                <span class="block truncate text-sm text-zinc-500">
                                    {{ $workout->weekday?->label() ?? __('Any day') }} · {{ trans_choice(':count exercise|:count exercises', $workout->items_count) }}
                                </span>
                            </span>

                            @if ($workout->items->isNotEmpty())
                                <span class="hidden shrink-0 gap-1 sm:flex" aria-hidden="true">
                                    @foreach ($workout->items->take(4) as $item)
                                        <x-exercise.thumb :exercise="$item->exercise()" size="sm" :interactive="false" wire:key="workout-{{ $workout->id }}-thumb-{{ $item->id }}" />
                                    @endforeach
                                </span>
                            @endif

                            <flux:icon.chevron-right variant="micro" class="shrink-0 text-zinc-400" />
                        </a>

                        @can('update', $program)
                            <flux:dropdown align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('Options for :name', ['name' => $workout->title()])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" wire:click="editWorkout({{ $workout->id }})">{{ __('Edit name and day') }}</flux:menu.item>
                                    <flux:menu.item icon="trash" variant="danger" wire:click="deleteWorkout({{ $workout->id }})" wire:confirm="{{ __('Delete :name and its exercises?', ['name' => $workout->title()]) }}">{{ __('Delete workout') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif

        @include('pages.workouts.form-modal')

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
</x-student.with-summary>
