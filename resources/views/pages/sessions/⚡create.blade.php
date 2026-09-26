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
        $workout = $requested ?? ($this->program ? app(SuggestWorkout::class)->handle($this->program) : null);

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
            ? $this->redirectRoute('agenda.index', ['semana' => $appointment->starts_at->toDateString()], navigate: true)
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

<section class="w-full max-w-2xl space-y-6">
    <div class="space-y-1">
        <flux:link :href="route('students.show', $student)" wire:navigate class="text-sm">← {{ $student->name }}</flux:link>
        <flux:heading size="xl" level="1">{{ __('Log workout') }}</flux:heading>
        <flux:subheading>
            {{ $program ? __('Program :name', ['name' => $program->name]) : __('No program yet: log a free workout with how it went.') }}
        </flux:subheading>
    </div>

    @if ($this->appointment)
        <flux:callout icon="calendar" data-test="session-appointment">
            <flux:callout.text>
                {{ __('Session of :date at :time. It will be marked as done.', [
                    'date' => $this->appointment->starts_at->translatedFormat('D d/m'),
                    'time' => $this->appointment->starts_at->format('H:i'),
                ]) }}
            </flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="performedOn" :label="__('Date')" type="date" :max="now()->toDateString()" required class="max-w-48" />

        @if ($this->workouts->isNotEmpty())
            <flux:field>
                <flux:label>{{ __('Workout') }}</flux:label>
                <x-lab.segmented-control
                    wire:model.live="workoutId"
                    :label="__('Workout')"
                    :options="$this->workouts->mapWithKeys(fn ($workout) => [$workout->id => $workout->label.($workout->name ? ' · '.$workout->name : '')])->put(0, __('Free workout'))->all()"
                />
                <flux:error name="workoutId" />
            </flux:field>
        @endif

        @if ($this->workout)
            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading>{{ __('Exercises') }}</flux:heading>
                    <span class="flex items-center gap-1.5 text-sm text-zinc-500" data-test="session-status">
                        <x-lab.status-badge :status="$this->status" /> {{ $this->status->label() }}
                    </span>
                </div>

                @forelse ($items as $index => $row)
                    @php($item = $this->plan->get($row['id']))
                    @continue($item === null)
                    @php($last = $this->lastPerformances->get($item->exercise_key))

                    <div
                        wire:key="row-{{ $row['id'] }}"
                        @class([
                            'space-y-3 rounded-xl border p-3 transition-opacity',
                            'border-zinc-200 dark:border-zinc-700' => $row['done'],
                            'border-dashed border-zinc-300 opacity-70 dark:border-zinc-700' => ! $row['done'],
                        ])
                        data-test="session-item"
                    >
                        <div class="flex items-center gap-3">
                            <x-exercise.thumb :exercise="$item->exercise()" />
                            <x-lab.toggle-switch
                                wire:model.live="items.{{ $index }}.done"
                                :label="$item->exercise()->name"
                                :description="__('Plan: :summary', ['summary' => collect([$item->sets.' × '.($item->reps ?: '—'), $item->load])->filter()->implode(' · ')])"
                                class="min-w-0 flex-1"
                            />
                        </div>

                        @if ($last)
                            <flux:text class="text-xs" data-test="session-item-last">
                                {{ __('Last time (:date): :summary', ['date' => $last->session->performed_on->format('d/m'), 'summary' => $last->summary()]) }}
                            </flux:text>
                        @endif

                        @if ($row['done'])
                            <div class="grid grid-cols-2 items-end gap-x-4 gap-y-3 sm:flex sm:flex-wrap sm:gap-3">
                                <flux:field class="col-span-2 sm:col-span-1">
                                    <flux:label>{{ __('Sets') }}</flux:label>
                                    <x-lab.number-stepper wire:model="items.{{ $index }}.sets" :label="__('Sets')" :min="1" :max="20" />
                                </flux:field>
                                <flux:input wire:model="items.{{ $index }}.reps" :label="__('Reps')" placeholder="10, 8-12" class="w-full sm:w-28" maxlength="20" />
                                <flux:input wire:model="items.{{ $index }}.load" :label="__('Load (kg)')" placeholder="22,5" inputmode="decimal" class="w-full sm:w-28" maxlength="10" />
                            </div>
                        @endif
                    </div>
                @empty
                    <flux:text>{{ __('This workout has no exercises yet. The session is logged with just how it went.') }}</flux:text>
                @endforelse
            </div>
        @endif

        <flux:field>
            <flux:label>{{ __('Effort') }}</flux:label>
            <flux:description>{{ __('How hard the session felt to the student.') }}</flux:description>
            <div class="flex flex-wrap items-center gap-3">
                <x-lab.segmented-control
                    wire:model.live="difficulty"
                    :label="__('Effort')"
                    :options="collect(App\Enums\SessionDifficulty::cases())->mapWithKeys(fn ($case) => [$case->value => (string) $case->value])->all()"
                />
                @if ($difficulty && ($level = App\Enums\SessionDifficulty::tryFrom($difficulty)))
                    <flux:text data-test="session-difficulty">{{ $level->label() }}</flux:text>
                @endif
            </div>
            <flux:error name="difficulty" />
        </flux:field>

        <flux:textarea
            wire:model="feedback"
            :label="__('How it went')"
            :placeholder="__('e.g., felt the left knee on the lunges; energy was low; raise the load on the leg press next time')"
            rows="3"
            maxlength="2000"
            data-test="session-feedback"
        />

        <div class="flex justify-end gap-2">
            <flux:button variant="filled" :href="route('students.show', $student)" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="session-save">{{ __('Save workout') }}</flux:button>
        </div>
    </form>
</section>
