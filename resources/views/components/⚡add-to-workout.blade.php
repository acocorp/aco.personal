<?php

use App\Actions\Programs\AddWorkoutItem;
use App\Data\CatalogExercise;
use App\Enums\RestrictionSeverity;
use App\Enums\StudentStatus;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentRestriction;
use App\Models\Workout;
use App\Services\ExerciseCatalog;
use App\Services\RestrictionChecker;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Adds exercises picked in the library to a student's workout without leaving
 * the library: pick the student, then a workout of a current or upcoming phase,
 * see what hits a restriction, and add. Opened with the add-to-workout event.
 */
new class extends Component {
    /** @var list<string> */
    public array $keys = [];

    public string $studentSearch = '';

    public ?string $studentUlid = null;

    public ?int $workoutId = null;

    /** The personal agreed to add exercises the student must avoid. */
    public bool $acceptAvoid = false;

    /** The workout the exercises went to, once added. */
    public ?int $addedTo = null;

    /**
     * @param  list<string>  $keys
     */
    #[On('add-to-workout')]
    public function start(array $keys): void
    {
        $this->keys = array_values(array_unique(array_filter($keys, is_string(...))));
        $this->reset('studentSearch', 'studentUlid', 'workoutId', 'acceptAvoid', 'addedTo');
        $this->resetValidation();
        unset($this->exercises, $this->student, $this->phases);

        if ($this->exercises->isNotEmpty()) {
            Flux::modal('add-to-workout')->show();
        }
    }

    /**
     * @return Collection<int, CatalogExercise>
     */
    #[Computed]
    public function exercises(): Collection
    {
        $catalog = app(ExerciseCatalog::class);

        return collect($this->keys)->map(fn (string $key) => $catalog->find($key))->filter()->values();
    }

    /**
     * Active students the personal can edit, by name.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function students(): Collection
    {
        return Student::query()
            ->visibleTo(Auth::user())
            ->where('status', StudentStatus::Active)
            ->when(trim($this->studentSearch) !== '', fn ($query) => $query->whereLike('name', '%'.trim($this->studentSearch).'%'))
            ->withCount(['programs as open_phases_count' => fn ($query) => $query->where('ends_on', '>=', now()->toDateString())])
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'ulid', 'name']);
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentUlid
            ? Student::query()->visibleTo(Auth::user())->with('restrictions')->where('ulid', $this->studentUlid)->first()
            : null;
    }

    /**
     * Phases still running or to come, each with its workouts.
     *
     * @return Collection<int, Program>
     */
    #[Computed]
    public function phases(): Collection
    {
        return $this->student?->programs()
            ->where('ends_on', '>=', now()->toDateString())
            ->with(['workouts' => fn ($query) => $query->withCount('items')])
            ->get() ?? collect();
    }

    #[Computed]
    public function workout(): ?Workout
    {
        return $this->phases->flatMap->workouts->firstWhere('id', $this->workoutId);
    }

    /**
     * The student's restrictions each exercise hits, by exercise key.
     *
     * @return Collection<string, Collection<int, StudentRestriction>>
     */
    #[Computed]
    public function conflicts(): Collection
    {
        if ($this->student === null) {
            return collect();
        }

        $checker = app(RestrictionChecker::class);

        return $this->exercises
            ->mapWithKeys(fn (CatalogExercise $exercise) => [$exercise->key() => $checker->conflicts($exercise, $this->student->restrictions)])
            ->filter(fn (Collection $conflicts) => $conflicts->isNotEmpty());
    }

    public function hitsAvoid(): bool
    {
        return $this->conflicts->flatten()->contains(fn (StudentRestriction $restriction) => $restriction->severity === RestrictionSeverity::Avoid);
    }

    public function pickStudent(string $ulid): void
    {
        $this->studentUlid = $ulid;
        $this->reset('workoutId', 'acceptAvoid');
        unset($this->student, $this->phases, $this->conflicts);

        abort_if($this->student === null, 404);
        Gate::authorize('update', $this->student);

        // One phase with one workout: nothing to choose.
        $workouts = $this->phases->flatMap->workouts;
        $this->workoutId = $workouts->count() === 1 ? $workouts->first()->id : null;
    }

    public function changeStudent(): void
    {
        $this->reset('studentUlid', 'workoutId', 'acceptAvoid');
        unset($this->student, $this->phases, $this->conflicts);
    }

    public function add(AddWorkoutItem $addItem): void
    {
        $this->resetErrorBag();
        $workout = $this->workout;

        if ($workout === null) {
            $this->addError('workoutId', __('Choose the workout.'));

            return;
        }

        Gate::authorize('update', $workout->program);

        if ($this->hitsAvoid() && ! $this->acceptAvoid) {
            $this->addError('acceptAvoid', __('Confirm you want to add exercises the student must avoid.'));

            return;
        }

        $this->exercises->each(fn (CatalogExercise $exercise) => $addItem->handle($workout, $exercise));

        $this->addedTo = $workout->id;
        $this->dispatch('exercises-added');
        Flux::toast(variant: 'success', text: trans_choice(':count exercise added to :workout.|:count exercises added to :workout.', $this->exercises->count(), ['workout' => $workout->title()]));
    }
}; ?>

<div>
    <x-kronofit.drawer
        name="add-to-workout"
        :title="__('Add to a workout')"
        :description="trans_choice(':count exercise selected|:count exercises selected', $this->exercises->count())"
        data-test="add-to-workout"
    >
        @if ($addedTo && $this->workout && $this->student)
            <x-kronofit.empty-state plain icon="check-circle" :title="__('Added to :workout of :name.', ['workout' => $this->workout->title(), 'name' => $this->student->name])" :description="__('Adjust sets, reps and load in the workout.')">
                <x-slot:actions>
                    <flux:button variant="primary" size="sm" :href="route('workouts.show', ['student' => $this->student, 'program' => $this->workout->program, 'workout' => $this->workout])" wire:navigate>{{ __('Open workout') }}</flux:button>
                    <flux:modal.close>
                        <flux:button size="sm">{{ __('Keep browsing') }}</flux:button>
                    </flux:modal.close>
                </x-slot:actions>
            </x-kronofit.empty-state>
        @else
            <div class="space-y-6">
                <ul class="flex flex-wrap gap-1.5" aria-label="{{ __('Exercises') }}">
                    @foreach ($this->exercises as $exercise)
                        @php($hits = $this->conflicts->get($exercise->key()))
                        <li wire:key="picked-{{ $exercise->key() }}" @class([
                            'flex h-8 max-w-full items-center gap-2 rounded-md border ps-1 pe-2.5 text-[13px]',
                            'border-red-500/40 text-ink' => $hits?->contains('severity', RestrictionSeverity::Avoid),
                            'border-amber-500/40 text-ink' => $hits && ! $hits->contains('severity', RestrictionSeverity::Avoid),
                            'border-line text-ink-muted' => ! $hits,
                        ])>
                            <x-exercise.thumb :exercise="$exercise" size="xs" :interactive="false" />
                            <span class="truncate">{{ $exercise->name }}</span>
                            @if ($hits)
                                <flux:icon.exclamation-triangle variant="micro" :class="'size-3.5 shrink-0 '.($hits->contains('severity', RestrictionSeverity::Avoid) ? 'text-danger' : 'text-warning')" />
                            @endif
                        </li>
                    @endforeach
                </ul>

                <div class="space-y-2">
                    <div class="eyebrow">{{ __('Student') }}</div>

                    @if ($student = $this->student)
                        <div class="flex items-center gap-3 rounded-lg border border-line bg-surface px-3 py-2">
                            <flux:avatar :name="$student->name" size="xs" />
                            <span class="min-w-0 flex-1 truncate text-sm font-medium text-ink">{{ $student->name }}</span>
                            <flux:button size="xs" variant="ghost" wire:click="changeStudent">{{ __('Change') }}</flux:button>
                        </div>
                    @else
                        <x-kronofit.search wire:model.live.debounce.250ms="studentSearch" :placeholder="__('Search by name')" size="sm" />
                        <x-kronofit.rows>
                            @forelse ($this->students as $option)
                                <x-kronofit.row dense :action="'pickStudent(\''.$option->ulid.'\')'" wire:key="student-{{ $option->ulid }}" data-test="add-to-workout-student">
                                    <x-slot:leading><flux:avatar :name="$option->name" size="xs" /></x-slot:leading>
                                    {{ $option->name }}
                                    <x-slot:meta>{{ $option->open_phases_count ? trans_choice(':count open phase|:count open phases', $option->open_phases_count) : __('No open phase') }}</x-slot:meta>
                                </x-kronofit.row>
                            @empty
                                <li><x-kronofit.empty-state plain :title="__('No students match your search.')" /></li>
                            @endforelse
                        </x-kronofit.rows>
                    @endif
                </div>

                @if ($this->student)
                    <div class="space-y-2">
                        <div class="eyebrow">{{ __('Workout') }}</div>

                        @forelse ($this->phases as $phase)
                            <div wire:key="phase-{{ $phase->ulid }}" class="space-y-1.5">
                                <div class="flex items-center gap-2 text-xs text-ink-subtle">
                                    <span class="font-medium text-ink-muted">{{ $phase->name }}</span>
                                    <span>{{ $phase->starts_on->format('d/m') }} – {{ $phase->ends_on->format('d/m') }}</span>
                                    <x-kronofit.status :value="$phase->status()" />
                                </div>

                                @if ($phase->workouts->isEmpty())
                                    <p class="text-sm text-ink-subtle">
                                        {{ __('This phase has no workouts yet.') }}
                                        <flux:link :href="route('programs.show', ['student' => $this->student, 'program' => $phase])" wire:navigate>{{ __('Add workout') }}</flux:link>
                                    </p>
                                @else
                                    <div role="radiogroup" aria-label="{{ __('Workout') }}" class="grid gap-1.5">
                                        @foreach ($phase->workouts as $option)
                                            <button
                                                type="button"
                                                role="radio"
                                                aria-checked="{{ $workoutId === $option->id ? 'true' : 'false' }}"
                                                wire:click="$set('workoutId', {{ $option->id }})"
                                                wire:key="workout-{{ $option->id }}"
                                                @class([
                                                    'flex items-center gap-3 rounded-lg border px-2 py-1.5 text-start transition-colors duration-150 ease-fluid focus-ring',
                                                    'border-ink bg-selected' => $workoutId === $option->id,
                                                    'border-line bg-surface hover:border-line-strong' => $workoutId !== $option->id,
                                                ])
                                                data-test="add-to-workout-option"
                                            >
                                                <x-workout.day :weekday="$option->weekday" size="sm" />
                                                <span class="min-w-0 flex-1">
                                                    <span class="block truncate text-sm font-medium text-ink">{{ $option->title() }}</span>
                                                    <span class="block text-xs text-ink-subtle">{{ trans_choice(':count exercise|:count exercises', $option->items_count) }}</span>
                                                </span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @empty
                            <x-kronofit.empty-state plain icon="clipboard-document-list" :title="__(':name has no open phase.', ['name' => $this->student->name])" :description="__('Create a phase and its workouts first.')">
                                <x-slot:actions>
                                    <flux:button size="sm" icon="plus" :href="route('programs.create', $this->student)" wire:navigate>{{ __('New program') }}</flux:button>
                                </x-slot:actions>
                            </x-kronofit.empty-state>
                        @endforelse

                        <flux:error name="workoutId" />
                    </div>

                    @if ($this->conflicts->isNotEmpty())
                        <x-kronofit.alert :tone="$this->hitsAvoid() ? 'danger' : 'warning'" :title="__(':name has restrictions', ['name' => $this->student->name])">
                            <ul class="space-y-0.5">
                                @foreach ($this->conflicts as $key => $hits)
                                    <li wire:key="conflict-{{ $key }}">
                                        <span class="text-ink">{{ $this->exercises->first(fn ($exercise) => $exercise->key() === $key)?->name }}</span>:
                                        {{ $hits->map(fn ($restriction) => $restriction->target_name.' ('.$restriction->severity->label().')')->implode(', ') }}
                                    </li>
                                @endforeach
                            </ul>
                            @if ($this->hitsAvoid())
                                <flux:checkbox wire:model="acceptAvoid" :label="__('Add them anyway')" class="mt-3" data-test="add-to-workout-accept" />
                                <flux:error name="acceptAvoid" />
                            @endif
                        </x-kronofit.alert>
                    @endif
                @endif
            </div>
        @endif

        @unless ($addedTo)
            <x-slot:footer>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" wire:click="add" :disabled="! $this->workout" data-test="add-to-workout-save">
                    {{ trans_choice('Add :count exercise|Add :count exercises', $this->exercises->count()) }}
                </flux:button>
            </x-slot:footer>
        @endunless
    </x-kronofit.drawer>
</div>
