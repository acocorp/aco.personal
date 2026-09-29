<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\RenewProgram;
use App\Livewire\Concerns\ManagesWorkoutForm;
use App\Models\Program;
use App\Models\Student;
use App\Models\Workout;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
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

        $renewal = $renew->handle($this->program, author: Auth::user());

        Flux::toast(variant: 'success', text: __('Phase cloned. It starts on :date.', ['date' => $renewal->starts_on->format('d/m/Y')]));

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

@php
    $status = $program->status();
    $running = in_array($status, [App\Enums\ProgramStatus::Active, App\Enums\ProgramStatus::Expiring], true);
    $emptyHint = __('Add one workout for each training day, like "Upper body" on Monday and "Legs" on Wednesday.');
@endphp

<x-kronofit.page :title="$program->name">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="shrink-0 text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('students.show', $student)" wire:navigate variant="subtle" class="min-w-0 truncate text-sm">{{ $student->name }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('students.show', $student).'#fases'" wire:navigate variant="subtle" class="shrink-0 text-sm" data-test="crumb-phases">{{ __('Phases') }}</flux:link>
    </x-slot:context>

    <x-slot:badges>
        <x-kronofit.status :value="$status" data-test="program-status" />
    </x-slot:badges>

    <x-slot:meta>
        <span class="tabular-nums">{{ $program->starts_on->format('d/m/Y') }} – {{ $program->ends_on->format('d/m/Y') }}</span>
        @if ($running)
            · {{ trans_choice(':count day left|:count days left', $program->daysLeft()) }}
        @endif
        · {{ trans_choice(':count workout|:count workouts', $this->workouts->count()) }}
    </x-slot:meta>

    <x-slot:actions>
        <flux:button size="sm" icon="user" class="lg:hidden" x-on:click="$dispatch('kf-side-panel', 'student-summary')" data-test="open-student-summary">{{ __('Student details') }}</flux:button>
        @can('update', $program)
            @if ($this->workouts->isNotEmpty())
                <flux:button size="sm" icon="clipboard-document-check" :href="route('sessions.create', $student)" wire:navigate>{{ __('Log workout') }}</flux:button>
            @endif
            <flux:button size="sm" icon="document-duplicate" wire:click="renew" wire:kf-confirm.safe="{{ __('Create a copy of this program for the next period?') }}" data-confirm-label="{{ __('Clone') }}" data-test="program-renew">{{ __('Clone') }}</flux:button>
            <flux:dropdown align="end">
                <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions')" />
                <flux:menu>
                    <flux:menu.item icon="pencil" wire:click="editProgram">{{ __('Edit program') }}</flux:menu.item>
                    <flux:menu.separator />
                    <flux:menu.item
                        icon="trash"
                        variant="danger"
                        wire:click="deleteProgram"
                        wire:kf-confirm="{{ __('Delete this program and its workouts?') }}"
                        data-confirm-label="{{ __('Delete') }}"
                    >{{ __('Delete program') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @endcan
    </x-slot:actions>

    <x-student.with-summary :student="$student" :program="$program">
        <div class="space-y-8">
            @if ($this->workouts->isNotEmpty())
                <x-kronofit.section :title="__('Week')">
                    <x-workout.week :workouts="$this->workouts" :student="$student" :program="$program" />
                </x-kronofit.section>
            @endif

            <x-kronofit.section :title="__('Workouts')" :description="__('Open a workout to add its exercises.')">
                @if ($this->workouts->isNotEmpty())
                    @can('update', $program)
                        <x-slot:actions>
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="createWorkout" data-test="workout-add">{{ __('Add workout') }}</flux:button>
                        </x-slot:actions>
                    @endcan
                @endif

                @if ($this->workouts->isEmpty())
                    <x-kronofit.empty-state
                        icon="queue-list"
                        :title="__('This phase has no workouts yet.')"
                        :description="$emptyHint"
                        data-test="phase-empty"
                    >
                        @can('update', $program)
                            <x-slot:actions>
                                <flux:button size="sm" variant="primary" icon="plus" wire:click="createWorkout" data-test="workout-add-first">{{ __('Add workout') }}</flux:button>
                            </x-slot:actions>
                        @endcan
                    </x-kronofit.empty-state>
                @else
                    <x-kronofit.rows data-test="phase-workouts">
                        @foreach ($this->workouts as $workout)
                            <x-kronofit.row :href="route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout])" wire:key="workout-{{ $workout->id }}" data-test="phase-workout">
                                <x-slot:leading><x-workout.day :weekday="$workout->weekday" /></x-slot:leading>
                                {{ $workout->title() }}
                                <x-slot:meta>{{ $workout->weekday?->label() ?? __('Any day') }} · {{ trans_choice(':count exercise|:count exercises', $workout->items_count) }}</x-slot:meta>
                                <x-slot:trailing>
                                    @if ($workout->items->isNotEmpty())
                                        <span class="pointer-events-none hidden gap-1 sm:flex" aria-hidden="true">
                                            @foreach ($workout->items->take(4) as $item)
                                                <x-exercise.thumb :exercise="$item->exercise()" size="sm" :interactive="false" wire:key="workout-{{ $workout->id }}-thumb-{{ $item->id }}" />
                                            @endforeach
                                        </span>
                                    @endif
                                    @can('update', $program)
                                        <flux:dropdown align="end">
                                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Options for :name', ['name' => $workout->title()])" />
                                            <flux:menu>
                                                <flux:menu.item icon="pencil" wire:click="editWorkout({{ $workout->id }})">{{ __('Edit name and day') }}</flux:menu.item>
                                                <flux:menu.item
                                                    icon="trash"
                                                    variant="danger"
                                                    wire:click="deleteWorkout({{ $workout->id }})"
                                                    wire:kf-confirm="{{ __('Delete :name and its exercises?', ['name' => $workout->title()]) }}"
                                                    data-confirm-label="{{ __('Delete') }}"
                                                >{{ __('Delete workout') }}</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endcan
                                </x-slot:trailing>
                            </x-kronofit.row>
                        @endforeach
                    </x-kronofit.rows>
                @endif
            </x-kronofit.section>
        </div>
    </x-student.with-summary>

    @include('pages.workouts.form-modal')

    <x-kronofit.dialog name="edit-program" :title="__('Edit program')" focusable>
        <form wire:submit="saveProgram" class="space-y-5">
            <flux:input wire:model="name" :label="__('Name')" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="startsOn" :label="__('Starts on')" type="date" required />
                <flux:input wire:model="endsOn" :label="__('Ends on')" type="date" required />
            </div>
            <x-kronofit.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </x-kronofit.form-actions>
        </form>
    </x-kronofit.dialog>
</x-kronofit.page>
