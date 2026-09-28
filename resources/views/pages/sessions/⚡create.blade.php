<?php

use App\Actions\Sessions\FindLastPerformances;
use App\Actions\Sessions\LogWorkoutSession;
use App\Actions\Sessions\ParseLoad;
use App\Actions\Sessions\SuggestWorkout;
use App\Enums\SessionDifficulty;
use App\Enums\SessionStatus;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\SessionItemLog;
use App\Models\Student;
use App\Models\Workout;
use App\Models\WorkoutItem;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Log what the student did: the planned exercises come prefilled, with the
 * load from the last time each one was done.
 */
new class extends Component {
    /** Workout choice for a free workout, outside the program. */
    public const FREE = 0;

    #[Locked]
    public Student $student;

    #[Locked]
    public ?Program $program = null;

    #[Locked]
    public ?string $appointmentUlid = null;

    public int $workoutId = self::FREE;

    public string $performedOn = '';

    /** @var list<array{id: int, done: bool, sets: int, reps: string, load: string}> */
    public array $items = [];

    public ?int $difficulty = null;

    public string $feedback = '';

    public function mount(Student $student): void
    {
        Gate::authorize('update', $student);

        $this->student = $student;
        $this->performedOn = now()->toDateString();

        if ($ulid = request()->query('agenda')) {
            $appointment = $student->appointments()->where('ulid', $ulid)->first();
            abort_if($appointment === null, 404);

            if ($appointment->session()->exists()) {
                $this->redirectRoute('students.show', $student, navigate: true);

                return;
            }

            $this->appointmentUlid = $appointment->ulid;
            $this->performedOn = $appointment->starts_at->toDateString();
        }

        $requested = request()->query('treino')
            ? Workout::whereKey((int) request()->query('treino'))->whereHas('program', fn ($query) => $query->where('student_id', $student->id))->first()
            : null;

        $this->program = $requested?->program ?? $student->currentProgram(Date::parse($this->performedOn));
        $workout = $requested ?? ($this->program ? app(SuggestWorkout::class)->handle($this->program, Date::parse($this->performedOn)) : null);

        $this->workoutId = $workout?->id ?? self::FREE;
        $this->fillItems();
    }

    /**
     * @return Collection<int, Workout>
     */
    #[Computed]
    public function workouts(): Collection
    {
        return $this->program?->workouts()->get() ?? collect();
    }

    #[Computed]
    public function workout(): ?Workout
    {
        return $this->workouts->firstWhere('id', $this->workoutId);
    }

    /**
     * The planned exercises, keyed by id.
     *
     * @return Collection<int, WorkoutItem>
     */
    #[Computed]
    public function plan(): Collection
    {
        return $this->workout?->items()->get()->keyBy('id') ?? collect();
    }

    /**
     * @return Collection<string, SessionItemLog>
     */
    #[Computed]
    public function lastPerformances(): Collection
    {
        return app(FindLastPerformances::class)->handle($this->student, $this->plan->pluck('exercise_key')->unique()->values()->all());
    }

    #[Computed]
    public function appointment(): ?Appointment
    {
        return $this->appointmentUlid ? $this->student->appointments()->where('ulid', $this->appointmentUlid)->first() : null;
    }

    #[Computed]
    public function status(): SessionStatus
    {
        return SessionStatus::fromCounts(collect($this->items)->filter(fn (array $row) => (bool) $row['done'])->count(), count($this->items));
    }

    public function updatedWorkoutId(): void
    {
        $this->fillItems();
    }

    public function save(LogWorkoutSession $log): void
    {
        Gate::authorize('update', $this->student);

        $this->validate([
            'workoutId' => ['required', 'integer', Rule::in([self::FREE, ...$this->workouts->pluck('id')->all()])],
            'performedOn' => ['required', 'date', 'before_or_equal:today'],
            'difficulty' => ['nullable', Rule::enum(SessionDifficulty::class)],
            'feedback' => ['nullable', 'string', 'max:2000'],
            'items' => ['array'],
            'items.*.id' => ['required', 'integer'],
            'items.*.done' => ['boolean'],
            'items.*.sets' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.reps' => ['nullable', 'string', 'max:20'],
            'items.*.load' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (! blank($value) && ParseLoad::kilograms((string) $value) === null) {
                    $fail(__('Use a number of kilograms, e.g., 22.5.'));
                }
            }],
        ]);

        $appointment = $this->appointment;

        if ($appointment?->session()->exists()) {
            Flux::toast(variant: 'warning', text: __('A workout was already logged for this session.'));

            return;
        }

        // Exercise names and keys come from the plan, not from the form.
        $rows = collect($this->items)->keyBy('id');
        $items = $this->plan
            ->filter(fn (WorkoutItem $item) => $rows->has($item->id))
            ->map(fn (WorkoutItem $item) => [
                'workoutItemId' => $item->id,
                'exerciseKey' => $item->exercise_key,
                'exerciseName' => $item->exercise()->name,
                'done' => (bool) $rows[$item->id]['done'],
                'sets' => (int) $rows[$item->id]['sets'],
                'reps' => blank($rows[$item->id]['reps']) ? null : trim($rows[$item->id]['reps']),
                'loadKg' => ParseLoad::kilograms((string) $rows[$item->id]['load']),
            ])
            ->values()
            ->all();

        $log->handle(Auth::user(), $this->student, $this->workout, [
            'performedOn' => $this->performedOn,
            'status' => SessionStatus::fromCounts(collect($items)->where('done', true)->count(), count($items))->value,
            'difficulty' => $this->difficulty,
            'feedback' => trim($this->feedback),
            'items' => $items,
        ], $appointment);

        Flux::toast(variant: 'success', text: __('Workout logged.'));

        $appointment
            ? $this->redirectRoute('agenda.index', ['data' => $appointment->starts_at->toDateString()], navigate: true)
            : $this->redirectRoute('students.show', $this->student, navigate: true);
    }

    public function render()
    {
        return $this->view()->title(__('Log workout for :name', ['name' => $this->student->name]));
    }

    /**
     * One row per planned exercise, done by default, with the last load lifted
     * (or the planned load when it is a plain number of kilograms).
     */
    private function fillItems(): void
    {
        unset($this->workout, $this->plan, $this->lastPerformances, $this->status);

        $this->items = $this->plan
            ->map(function (WorkoutItem $item) {
                $kg = $this->lastPerformances->get($item->exercise_key)?->load_kg ?? ParseLoad::kilograms($item->load);

                return [
                    'id' => $item->id,
                    'done' => true,
                    'sets' => $item->sets,
                    'reps' => (string) $item->reps,
                    'load' => $kg !== null ? SessionItemLog::formatKilograms($kg) : '',
                ];
            })
            ->values()
            ->all();
    }
}; ?>

<x-kronofit.page width="form" :title="__('Log workout')" :description="$program ? __('Program :name', ['name' => $program->name]) : __('No program yet: log a free workout with how it went.')">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <flux:link :href="route('students.show', $student)" wire:navigate variant="subtle" class="truncate text-sm">{{ $student->name }}</flux:link>
    </x-slot:context>

    <form wire:submit="save" class="space-y-8">
        @if ($this->appointment)
            <x-kronofit.alert tone="info" icon="calendar" data-test="session-appointment">
                {{ __('Session of :date at :time. It will be marked as done.', [
                    'date' => $this->appointment->starts_at->translatedFormat('D d/m'),
                    'time' => $this->appointment->starts_at->format('H:i'),
                ]) }}
            </x-kronofit.alert>
        @endif

        <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
            <flux:input wire:model="performedOn" :label="__('Date')" type="date" :max="now()->toDateString()" required class="w-44" />

            @if ($this->workouts->isNotEmpty())
                <flux:field class="min-w-0">
                    <flux:label>{{ __('Workout') }}</flux:label>
                    <x-kronofit.segmented
                        wire:model.live="workoutId"
                        size="base"
                        :label="__('Workout')"
                        :options="$this->workouts->mapWithKeys(fn ($workout) => [$workout->id => $workout->title()])->put(0, __('Free workout'))->all()"
                    />
                    <flux:error name="workoutId" />
                </flux:field>
            @endif
        </div>

        @if ($this->workout)
            <x-kronofit.section :title="__('Exercises')" :count="count($items) ?: null">
                <x-slot:actions>
                    <span class="flex items-center gap-1.5 text-sm text-ink-muted" data-test="session-status">
                        <x-kronofit.status-icon :status="$this->status" /> {{ $this->status->label() }}
                    </span>
                </x-slot:actions>

                @if ($items === [])
                    <p class="text-sm text-ink-subtle">{{ __('This workout has no exercises yet. The session is logged with just how it went.') }}</p>
                @else
                    <ul role="list" class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface">
                        @foreach ($items as $index => $row)
                            @php
                                $item = $this->plan->get($row['id']);
                            @endphp
                            @continue($item === null)
                            @php
                                $last = $this->lastPerformances->get($item->exercise_key);
                            @endphp

                            <li wire:key="row-{{ $row['id'] }}" @class(['space-y-3 px-3 py-3 transition-opacity sm:px-4', 'opacity-60' => ! $row['done']]) data-test="session-item">
                                <div class="flex items-center gap-3">
                                    <x-exercise.thumb :exercise="$item->exercise()" />
                                    <flux:switch
                                        wire:model.live="items.{{ $index }}.done"
                                        :label="$item->exercise()->name"
                                        :description="__('Plan: :summary', ['summary' => collect([$item->sets.' × '.($item->reps ?: '—'), $item->load])->filter()->implode(' · ')])"
                                        class="min-w-0 flex-1"
                                    />
                                </div>

                                @if ($last)
                                    <p class="flex items-center gap-1.5 text-xs text-ink-subtle" data-test="session-item-last">
                                        <flux:icon.clock variant="micro" class="size-3.5" />
                                        {{ __('Last time (:date): :summary', ['date' => $last->session->performed_on->format('d/m'), 'summary' => $last->summary()]) }}
                                    </p>
                                @endif

                                @if ($row['done'])
                                    <div class="grid grid-cols-2 items-end gap-3 sm:flex sm:flex-wrap">
                                        <flux:field class="col-span-2 sm:col-span-1">
                                            <flux:label>{{ __('Sets') }}</flux:label>
                                            <x-kronofit.stepper wire:model="items.{{ $index }}.sets" :label="__('Sets')" :min="1" :max="20" />
                                        </flux:field>
                                        <flux:input wire:model="items.{{ $index }}.reps" :label="__('Reps')" placeholder="10, 8-12" class="w-full sm:w-28" maxlength="20" />
                                        <flux:input wire:model="items.{{ $index }}.load" :label="__('Load (kg)')" placeholder="22,5" inputmode="decimal" class="w-full sm:w-28" maxlength="10" />
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-kronofit.section>
        @endif

        <x-kronofit.section :title="__('How it went')">
            <flux:field>
                <flux:label>{{ __('Effort') }}</flux:label>
                <flux:description>{{ __('How hard the session felt to the student.') }}</flux:description>
                <div class="flex flex-wrap items-center gap-3">
                    <x-kronofit.segmented
                        wire:model.live="difficulty"
                        size="base"
                        :label="__('Effort')"
                        :options="collect(App\Enums\SessionDifficulty::cases())->mapWithKeys(fn ($case) => [$case->value => (string) $case->value])->all()"
                    />
                    @if ($difficulty && ($level = App\Enums\SessionDifficulty::tryFrom($difficulty)))
                        <span class="text-sm text-ink-muted" data-test="session-difficulty">{{ $level->label() }}</span>
                    @endif
                </div>
                <flux:error name="difficulty" />
            </flux:field>

            <flux:textarea
                wire:model="feedback"
                :aria-label="__('How it went')"
                :placeholder="__('e.g., felt the left knee on the lunges; energy was low; raise the load on the leg press next time')"
                rows="3"
                maxlength="2000"
                data-test="session-feedback"
            />
        </x-kronofit.section>

        <x-kronofit.form-actions divided>
            <flux:button variant="ghost" :href="route('students.show', $student)" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="session-save">{{ __('Save workout') }}</flux:button>
        </x-kronofit.form-actions>
    </form>
</x-kronofit.page>
