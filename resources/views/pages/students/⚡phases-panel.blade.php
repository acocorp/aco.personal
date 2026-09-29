<?php

use App\Actions\Programs\RenewProgram;
use App\Enums\DurationUnit;
use App\Livewire\Concerns\ChoosesPhasePeriod;
use App\Models\Program;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The Phases tab: the phase on and the next ones, then the past ones, as cards with
 * their workouts, who made them and when. A card opens a drawer with the workouts
 * and exercises, where the phase renews into a new one at the end of the line.
 */
new class extends Component {
    use ChoosesPhasePeriod;

    #[Locked]
    public Student $student;

    public ?string $selectedUlid = null;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student;
    }

    /**
     * @return Collection<int, Program>
     */
    #[Computed]
    public function phases(): Collection
    {
        return $this->student->programs()
            ->with(['author:id,name', 'template:id,name', 'workouts.items'])
            ->get();
    }

    /**
     * On now and coming, the one on first.
     *
     * @return Collection<int, Program>
     */
    #[Computed]
    public function current(): Collection
    {
        $today = now()->startOfDay();

        return $this->phases
            ->filter(fn (Program $phase) => $phase->ends_on->gte($today))
            ->sortBy([fn (Program $a, Program $b) => [$a->starts_on->toDateString(), $a->id] <=> [$b->starts_on->toDateString(), $b->id]])
            ->values();
    }

    /**
     * The phase the student trains with today (the same rule as everywhere else),
     * while it is on. Null when none has started or it already ended.
     */
    #[Computed]
    public function onNow(): ?Program
    {
        $today = now()->startOfDay();
        $current = $this->student->currentProgram();

        return $current && $current->starts_on->lte($today) && $current->ends_on->gte($today) ? $current : null;
    }

    /**
     * Ended, the latest first.
     *
     * @return Collection<int, Program>
     */
    #[Computed]
    public function past(): Collection
    {
        $today = now()->startOfDay();

        return $this->phases->filter(fn (Program $phase) => $phase->ends_on->lt($today))->values();
    }

    #[Computed]
    public function selected(): ?Program
    {
        return $this->selectedUlid
            ? $this->student->programs()
                ->with(['author:id,name', 'template:id,name', 'workouts.items'])
                ->where('ulid', $this->selectedUlid)
                ->first()
            : null;
    }

    public function open(string $ulid): void
    {
        Gate::authorize('view', $this->student);

        $this->selectedUlid = $ulid;
        unset($this->selected);
        abort_if($this->selected === null, 404);

        Flux::modal('phase')->show();
    }

    /**
     * Renewing starts where a new phase would, for the same length as the original.
     */
    public function startRenew(): void
    {
        $program = $this->selected;
        abort_if($program === null, 404);
        Gate::authorize('update', $program);

        [$unit, $amount] = DurationUnit::fit($program->starts_on, $program->ends_on);
        $this->fillPeriod($this->student->nextPhaseStartsOn(), $unit, min($amount, $unit->max()));
        $this->resetValidation();

        Flux::modal('phase')->close();
        Flux::modal('renew-phase')->show();
    }

    public function renew(RenewProgram $renew): void
    {
        $program = $this->selected;
        abort_if($program === null, 404);
        Gate::authorize('update', $program);

        $period = $this->validatedPeriod();

        $renewal = $renew->handle(
            $program,
            author: Auth::user(),
            startsOn: Carbon::parse($period['startsOn']),
            endsOn: Carbon::parse($period['endsOn']),
        );

        Flux::toast(variant: 'success', text: __('Phase cloned. It starts on :date.', ['date' => $renewal->starts_on->format('d/m/Y')]));

        $this->redirectRoute('programs.show', ['student' => $this->student, 'program' => $renewal], navigate: true);
    }
}; ?>

@php
    $follow = $this->student->phaseToFollow();
    $canEdit = auth()->user()->can('update', $student);
@endphp

<div class="space-y-8">
    <x-kronofit.section :title="__('On now and next')" :description="__('The phase on now and the ones already planned.')">
        @if ($canEdit)
            <x-slot:actions>
                <flux:button size="sm" icon="plus" :href="route('programs.create', $student)" wire:navigate>{{ __('New program') }}</flux:button>
            </x-slot:actions>
        @endif

        @if ($this->current->isNotEmpty())
            <ul role="list" class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface" data-test="student-phases-current">
                @foreach ($this->current as $phase)
                    @include('pages.students.phase-card', ['phase' => $phase, 'isCurrent' => $phase->is($this->onNow)])
                @endforeach
            </ul>
        @elseif ($this->past->isNotEmpty())
            <x-kronofit.empty-state icon="clipboard-document-list" :title="__('No phase on now.')" :description="__('Clone a past phase below, or create a new one.')" data-test="programs-none-on" />
        @else
            <x-kronofit.empty-state icon="clipboard-document-list" :title="__('No programs yet.')" :description="__('A phase groups the workouts of a period, each planned for a weekday.')" />
        @endif
    </x-kronofit.section>

    @if ($this->past->isNotEmpty())
        <x-kronofit.section :title="__('Past phases')" :description="__('Open one to see its workouts, or clone it.')">
            <ul role="list" class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface" data-test="student-phases-past">
                @foreach ($this->past as $phase)
                    @include('pages.students.phase-card', ['phase' => $phase, 'isCurrent' => false])
                @endforeach
            </ul>
        </x-kronofit.section>
    @endif

    <x-kronofit.drawer name="phase" size="md">
        @if ($phase = $this->selected)
            <x-slot:heading>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-ink" data-test="phase-drawer-name">{{ $phase->name }}</h2>
                    @include('pages.students.phase-badges', ['phase' => $phase, 'isCurrent' => $phase->is($this->onNow)])
                </div>
                <p class="mt-0.5 text-sm text-ink-muted tabular-nums">
                    <x-kronofit.meta :items="[$phase->starts_on->format('d/m/Y').' – '.$phase->ends_on->format('d/m/Y'), $phase->lengthLabel(), $phase->source()]" />
                </p>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-subtle">
                    @if ($phase->author)
                        <span class="inline-flex items-center gap-1.5" data-test="phase-drawer-author">
                            <flux:avatar :name="$phase->author->name" :initials="$phase->author->initials()" size="xs" />
                            {{ $phase->author->name }}
                        </span>
                    @endif
                    <span class="inline-flex items-center gap-1 tabular-nums" title="{{ __('Creation date') }}: {{ $phase->created_at->format('d/m/Y') }}">
                        <flux:icon.calendar variant="micro" class="size-3.5" />
                        <span class="sr-only">{{ __('Creation date') }}:</span>
                        {{ $phase->created_at->format('d/m/Y') }}
                    </span>
                </p>
            </x-slot:heading>

            @if ($phase->workouts->isEmpty())
                <p class="text-sm text-ink-subtle">{{ __('This phase had no workouts.') }}</p>
            @else
                <div class="space-y-6" data-test="phase-drawer-workouts">
                    @foreach ($phase->workouts as $workout)
                        <section wire:key="phase-workout-{{ $workout->id }}" class="space-y-2">
                            <div class="flex items-center gap-2">
                                <x-workout.day :weekday="$workout->weekday" />
                                <div class="min-w-0">
                                    <h3 class="truncate text-sm font-semibold text-ink">{{ $workout->title() }}</h3>
                                    <p class="text-xs text-ink-subtle">{{ $workout->weekday?->label() ?? __('Any day') }} · {{ trans_choice(':count exercise|:count exercises', $workout->items->count()) }}</p>
                                </div>
                            </div>
                            @if ($workout->items->isNotEmpty())
                                <x-workout.exercise-list :items="$workout->items" />
                            @endif
                        </section>
                    @endforeach
                </div>
            @endif

            <x-slot:footer>
                <flux:button size="sm" variant="ghost" :href="route('programs.show', ['student' => $student, 'program' => $phase])" wire:navigate data-test="phase-drawer-open">{{ __('Open phase') }}</flux:button>
                @can('update', $phase)
                    <flux:button size="sm" variant="primary" icon="document-duplicate" wire:click="startRenew" data-test="phase-drawer-renew">{{ __('Clone') }}</flux:button>
                @endcan
            </x-slot:footer>
        @endif
    </x-kronofit.drawer>

    <x-kronofit.dialog name="renew-phase" :title="__('Clone phase')" :description="$this->selected ? __('Creates a new phase for the student with a copy of the workouts of :name.', ['name' => $this->selected->name]) : null">
        <form wire:submit="renew" class="space-y-5" data-test="renew-form">
            @include('pages.programs.period-fields', ['startsHint' => $follow ? __('The phase :name runs until :date.', ['name' => $follow->name, 'date' => $follow->ends_on->format('d/m/Y')]) : null])

            <x-kronofit.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="renew-confirm">{{ __('Clone phase') }}</flux:button>
            </x-kronofit.form-actions>
        </form>
    </x-kronofit.dialog>
</div>
