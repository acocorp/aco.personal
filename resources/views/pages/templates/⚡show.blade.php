<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\MoveWorkout;
use App\Actions\Programs\SummarizeActivation;
use App\Actions\ProgramTemplates\ApplyProgramTemplate;
use App\Actions\ProgramTemplates\DuplicateProgramTemplate;
use App\Data\WorkoutActivation;
use App\Enums\StudentStatus;
use App\Livewire\Concerns\ManagesTemplateDetails;
use App\Livewire\Concerns\ManagesWorkoutForm;
use App\Models\ProgramTemplate;
use App\Models\Student;
use App\Models\Workout;
use App\Models\WorkoutItem;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A program template: its details and its workouts in order (A, B, C...), reordered
 * by drag or keyboard. Opening a workout leads to its exercises. From here the
 * personal applies it to a student, which creates a new, independent phase.
 */
new class extends Component {
    use ManagesTemplateDetails, ManagesWorkoutForm;

    #[Locked]
    public ProgramTemplate $template;

    public string $studentSearch = '';

    public ?string $studentUlid = null;

    public string $startsOn = '';

    public int $applyWeeks = 8;

    public function mount(ProgramTemplate $template): void
    {
        Gate::authorize('view', $template);

        $this->template = $template;
    }

    /**
     * @return Collection<int, Workout>
     */
    #[Computed]
    public function workouts(): Collection
    {
        return $this->template->workouts()->withCount('items')->with('items')->get();
    }

    /**
     * The areas each workout trains, by workout id: its focus and its small body map.
     *
     * @return array<int, WorkoutActivation>
     */
    #[Computed]
    public function activations(): array
    {
        $summarize = app(SummarizeActivation::class);

        return $this->workouts
            ->mapWithKeys(fn (Workout $workout) => [$workout->id => $summarize->handle($workout->items->map(fn (WorkoutItem $item) => $item->exercise()))])
            ->all();
    }

    public function createWorkout(): void
    {
        Gate::authorize('update', $this->template);

        $this->openWorkoutForm();
    }

    public function editWorkout(int $workoutId): void
    {
        Gate::authorize('update', $this->template);

        $this->openWorkoutForm($this->template->workouts()->findOrFail($workoutId));
    }

    public function saveWorkout(AddWorkout $addWorkout): void
    {
        Gate::authorize('update', $this->template);

        $data = $this->validatedWorkout();

        if ($this->editingWorkoutId) {
            $this->template->workouts()->findOrFail($this->editingWorkoutId)->update($data);
            Flux::toast(variant: 'success', text: __('Workout saved.'));
        } else {
            $addWorkout->handle($this->template, $data['name'], $data['weekday']);
            Flux::toast(variant: 'success', text: __('Workout added. Open it to add the exercises.'));
        }

        $this->template->touch();
        Flux::modal('workout-form')->close();
        unset($this->workouts, $this->activations);
    }

    public function moveWorkout(int $workoutId, int $position, MoveWorkout $move): void
    {
        Gate::authorize('update', $this->template);

        $move->handle($this->template, $workoutId, $position);

        $this->template->touch();
        unset($this->workouts, $this->activations);
    }

    public function deleteWorkout(int $workoutId): void
    {
        Gate::authorize('update', $this->template);

        $this->template->workouts()->findOrFail($workoutId)->delete();

        $this->template->touch();
        Flux::toast(variant: 'success', text: __('Workout deleted.'));
        unset($this->workouts, $this->activations);
    }

    public function editDetails(): void
    {
        Gate::authorize('update', $this->template);

        $this->fillTemplateDetails($this->template);

        Flux::modal('template-form')->show();
    }

    public function saveDetails(): void
    {
        Gate::authorize('update', $this->template);

        $this->template->update($this->validatedTemplateDetails());

        Flux::modal('template-form')->close();
        Flux::toast(variant: 'success', text: __('Schedule saved.'));
    }

    public function duplicate(DuplicateProgramTemplate $duplicate): void
    {
        Gate::authorize('view', $this->template);
        Gate::authorize('create', ProgramTemplate::class);

        $copy = $duplicate->handle($this->template, Auth::user());

        Flux::toast(variant: 'success', text: __('Schedule duplicated. The copy is independent.'));

        $this->redirectRoute('templates.show', $copy, navigate: true);
    }

    public function delete(): void
    {
        Gate::authorize('delete', $this->template);

        $this->template->delete();

        Flux::toast(variant: 'success', text: __('Schedule deleted. Phases created from it stay as they are.'));

        $this->redirectRoute('templates.index', navigate: true);
    }

    /**
     * Active students the personal can plan for, by name.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function students(): Collection
    {
        $search = trim($this->studentSearch);

        return Student::query()
            ->visibleTo(Auth::user())
            ->where('status', StudentStatus::Active)
            ->when($search !== '', fn ($query) => $query->whereLike('name', "%{$search}%"))
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'ulid', 'name', 'team_id', 'personal_id']);
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentUlid
            ? Student::query()->visibleTo(Auth::user())->where('ulid', $this->studentUlid)->first()
            : null;
    }

    public function startApply(): void
    {
        Gate::authorize('view', $this->template);

        $this->reset('studentSearch', 'studentUlid');
        $this->startsOn = now()->toDateString();
        $this->applyWeeks = $this->template->duration_weeks;
        $this->resetValidation();
        unset($this->student);

        Flux::modal('apply-template')->show();
    }

    public function pickStudent(string $ulid): void
    {
        $this->studentUlid = $ulid;
        unset($this->student);

        abort_if($this->student === null, 404);
    }

    public function apply(ApplyProgramTemplate $apply): void
    {
        Gate::authorize('view', $this->template);

        $this->validate([
            'studentUlid' => ['required', 'string'],
            'startsOn' => ['required', 'date'],
            'applyWeeks' => ['required', 'integer', 'min:1', 'max:'.ProgramTemplate::MAX_WEEKS],
        ], [
            'studentUlid.required' => __('Pick a student.'),
        ]);

        $student = $this->student;
        abort_if($student === null, 404);
        Gate::authorize('update', $student);

        $program = $apply->handle($this->template, $student, $this->startsOn, $this->applyWeeks);

        Flux::toast(variant: 'success', text: __('Phase created for :name from the schedule.', ['name' => $student->name]));

        $this->redirectRoute('programs.show', ['student' => $student, 'program' => $program], navigate: true);
    }

    public function render()
    {
        return $this->view()->title($this->template->name.' · '.__('Schedules'));
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $template);
    $emptyHint = __('Add one workout per training day, like A · Chest + Triceps and B · Back + Biceps. Open each one to add its exercises.');
    $current = $this->student?->currentProgram();
@endphp

<x-kronofit.page width="wide" :title="$template->name">
    <x-slot:context>
        <flux:link :href="route('templates.index')" wire:navigate variant="subtle" class="inline-flex items-center gap-1 text-sm">
            <flux:icon.arrow-left variant="micro" class="size-3.5" />{{ __('Schedules') }}
        </flux:link>
    </x-slot:context>

    <x-slot:meta>
        <x-kronofit.meta class="tabular-nums" :items="[
            trans_choice(':count week|:count weeks', $template->duration_weeks),
            trans_choice(':count workout|:count workouts', $this->workouts->count()),
            $template->author ? __('By :name', ['name' => $template->author->name]) : null,
        ]" />
    </x-slot:meta>

    <x-slot:actions>
        <flux:button size="sm" variant="primary" icon="user-plus" wire:click="startApply" :disabled="$this->workouts->isEmpty()" data-test="template-apply">{{ __('Apply to student') }}</flux:button>
        <livewire:pages::templates.share-link :template="$template" wire:key="share-template" />
        <flux:dropdown align="end">
            <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions')" />
            <flux:menu>
                @if ($canEdit)
                    <flux:menu.item icon="pencil" wire:click="editDetails" data-test="template-edit">{{ __('Edit details') }}</flux:menu.item>
                @endif
                @can('create', App\Models\ProgramTemplate::class)
                    <flux:menu.item
                        icon="document-duplicate"
                        wire:click="duplicate"
                        wire:kf-confirm.safe="{{ __('Duplicate this schedule?') }}"
                        data-confirm-body="{{ __('The copy is independent: changing one never changes the other.') }}"
                        data-confirm-label="{{ __('Duplicate') }}"
                        data-test="template-duplicate"
                    >{{ __('Duplicate schedule') }}</flux:menu.item>
                @endcan
                @can('delete', $template)
                    <flux:menu.separator />
                    <flux:menu.item
                        icon="trash"
                        variant="danger"
                        wire:click="delete"
                        wire:kf-confirm="{{ __('Delete the schedule :name?', ['name' => $template->name]) }}"
                        data-confirm-body="{{ __('Phases already created from it stay as they are. Its public links stop working.') }}"
                        data-confirm-label="{{ __('Delete') }}"
                    >{{ __('Delete schedule') }}</flux:menu.item>
                @endcan
            </flux:menu>
        </flux:dropdown>
    </x-slot:actions>

    <div class="space-y-8">
        @if ($template->description || $template->tags)
            <div class="space-y-2">
                @if ($template->description)
                    <p class="max-w-2xl text-sm text-ink-muted">{{ $template->description }}</p>
                @endif
                @if ($template->tags)
                    <div class="flex flex-wrap gap-1.5" data-test="template-tags-list">
                        @foreach ($template->tags as $tag)
                            <x-kronofit.chip wire:key="tag-{{ $loop->index }}">{{ $tag }}</x-kronofit.chip>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <x-kronofit.section :title="__('Workouts')" :count="$this->workouts->count() ?: null" :description="$this->workouts->isNotEmpty() ? __('Drag to change the order. Open a workout to set its exercises.') : null">
            @if ($canEdit && $this->workouts->isNotEmpty())
                <x-slot:actions>
                    <flux:button size="sm" icon="plus" wire:click="createWorkout" data-test="template-workout-add">{{ __('Add workout') }}</flux:button>
                </x-slot:actions>
            @endif

            @if ($this->workouts->isEmpty())
                <x-kronofit.empty-state icon="queue-list" :title="__('This schedule has no workouts yet.')" :description="$emptyHint" data-test="template-empty">
                    @if ($canEdit)
                        <x-slot:actions>
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="createWorkout" data-test="template-workout-add-first">{{ __('Add workout') }}</flux:button>
                        </x-slot:actions>
                    @endif
                </x-kronofit.empty-state>
            @else
                <x-kronofit.reorder-list handler="moveWorkout" :label="__('Workouts of :name', ['name' => $template->name])">
                    @foreach ($this->workouts as $workout)
                        @php
                            $letter = App\Models\ProgramTemplate::letter($loop->index);
                            $activation = $this->activations[$workout->id];
                        @endphp
                        <li
                            wire:key="workout-{{ $workout->id }}"
                            wire:sort:item="{{ $workout->id }}"
                            data-reorder-id="{{ $workout->id }}"
                            data-reorder-label="{{ $letter }} · {{ $workout->title() }}"
                            :class="grabbed === '{{ $workout->id }}' && 'relative z-10 scale-[1.01] bg-surface-2 shadow-float'"
                            class="group relative flex items-center gap-3 bg-surface px-2 py-3 transition-[scale,box-shadow,background-color] duration-200 ease-fluid hover:bg-hover sm:px-3"
                            data-test="template-workout"
                        >
                            @if ($canEdit)
                                <x-kronofit.reorder-handle :label="$workout->title()" class="relative z-10" />
                            @endif

                            <span class="grid size-10 shrink-0 place-items-center rounded-md bg-ink text-sm font-semibold text-canvas" aria-hidden="true">{{ $letter }}</span>

                            <div class="min-w-0 flex-1">
                                <a
                                    href="{{ route('templates.workouts.show', ['template' => $template, 'workout' => $workout]) }}"
                                    wire:navigate
                                    class="block truncate text-sm font-semibold tracking-wide text-ink uppercase after:absolute after:inset-0 focus-visible:outline-none"
                                ><span class="sr-only">{{ $letter }} · </span>{{ $workout->title() }}</a>
                                <x-kronofit.meta class="text-xs text-ink-subtle" :items="[
                                    trans_choice(':count exercise|:count exercises', $workout->items_count),
                                    $workout->weekday?->label(),
                                ]" />
                                @include('pages.templates.workout-focus', ['activation' => $activation])
                            </div>

                            @if ($workout->items->isNotEmpty())
                                <span class="pointer-events-none hidden gap-1 md:flex" aria-hidden="true">
                                    @foreach ($workout->items->take(4) as $item)
                                        <x-exercise.thumb :exercise="$item->exercise()" size="sm" :interactive="false" wire:key="workout-{{ $workout->id }}-thumb-{{ $item->id }}" />
                                    @endforeach
                                </span>
                                <x-exercise.body-map :activation="$activation" class="h-14" data-test="workout-activation-thumb" />
                            @endif

                            @if ($canEdit)
                                <flux:dropdown align="end" class="relative z-10">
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
                            @endif
                        </li>
                    @endforeach
                </x-kronofit.reorder-list>
            @endif
        </x-kronofit.section>
    </div>

    @include('pages.workouts.form-modal')

    <x-kronofit.dialog name="template-form" :title="__('Edit schedule')" focusable>
        <form wire:submit="saveDetails" class="space-y-5">
            @include('pages.templates.details-fields')

            <x-kronofit.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="template-save">{{ __('Save') }}</flux:button>
            </x-kronofit.form-actions>
        </form>
    </x-kronofit.dialog>

    <x-kronofit.dialog name="apply-template" :title="__('Apply schedule')" :description="__('Creates a new phase for the student with a copy of these workouts. Later changes to the phase or the schedule do not affect each other.')">
        <form wire:submit="apply" class="space-y-5" data-test="apply-form">
            @if ($this->student)
                <div class="flex items-center justify-between gap-3 rounded-lg bg-surface-2 px-3 py-2.5">
                    <div class="min-w-0">
                        <div class="eyebrow">{{ __('Student') }}</div>
                        <div class="truncate text-sm font-medium text-ink" data-test="apply-student">{{ $this->student->name }}</div>
                        @if ($current)
                            <p class="text-xs text-ink-subtle">{{ __('Current phase :name until :date.', ['name' => $current->name, 'date' => $current->ends_on->format('d/m/Y')]) }}</p>
                        @endif
                    </div>
                    <flux:button size="sm" variant="ghost" wire:click="$set('studentUlid', null)">{{ __('Change') }}</flux:button>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="startsOn" :label="__('Starts on')" type="date" required data-test="apply-starts-on" />
                    <flux:field>
                        <flux:label>{{ __('Duration') }}</flux:label>
                        <div class="flex items-center gap-2">
                            <x-kronofit.stepper wire:model="applyWeeks" :label="__('Weeks')" :min="1" :max="App\Models\ProgramTemplate::MAX_WEEKS" />
                            <span class="text-sm text-ink-muted">{{ __('weeks') }}</span>
                        </div>
                        <flux:error name="applyWeeks" />
                    </flux:field>
                </div>
            @else
                <div class="space-y-2">
                    <x-kronofit.search wire:model.live.debounce.250ms="studentSearch" size="sm" :placeholder="__('Search student')" data-test="apply-student-search" />

                    @if ($this->students->isEmpty())
                        <p class="px-1 py-3 text-sm text-ink-subtle">{{ __('No active student found.') }}</p>
                    @else
                        <x-kronofit.rows flush class="-mx-2">
                            @foreach ($this->students as $option)
                                <x-kronofit.row dense :action="'pickStudent(\''.$option->ulid.'\')'" wire:key="apply-student-{{ $option->ulid }}" data-test="apply-student-option">{{ $option->name }}</x-kronofit.row>
                            @endforeach
                        </x-kronofit.rows>
                    @endif
                    <flux:error name="studentUlid" />
                </div>
            @endif

            <x-kronofit.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" :disabled="! $this->student" data-test="apply-confirm">{{ __('Create phase') }}</flux:button>
            </x-kronofit.form-actions>
        </form>
    </x-kronofit.dialog>
</x-kronofit.page>
