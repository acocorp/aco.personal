<?php

use App\Actions\Agenda\FindPhasesToRenew;
use App\Actions\Programs\Renew;
use App\Actions\Sessions\SuggestWorkout;
use App\Enums\AppointmentStatus;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Livewire\Concerns\MarksAppointments;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    use InteractsWithTrainers, MarksAppointments;

    public const ATTENTION_LIMIT = 4;

    /**
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function today(): Collection
    {
        return $this->appointments(now()->startOfDay(), now()->endOfDay())->get();
    }

    #[Computed]
    public function next(): ?Appointment
    {
        return $this->today->first(fn (Appointment $appointment) => $appointment->status === AppointmentStatus::Scheduled && $appointment->ends_at->gte(now()));
    }

    #[Computed]
    public function nextWorkout(): ?Workout
    {
        $program = $this->next?->student?->currentProgram();

        return $program ? app(SuggestWorkout::class)->handle($program)?->load('items') : null;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    #[Computed]
    public function weekly(): array
    {
        $monday = now()->startOfWeek(CarbonInterface::MONDAY);

        $days = WorkoutSession::query()
            ->whereIn('student_id', Student::visibleTo(Auth::user())->select('id'))
            ->where('status', '!=', SessionStatus::Skipped)
            ->whereBetween('performed_on', [$monday->toDateString(), $monday->copy()->addDays(6)->toDateString()])
            ->pluck('performed_on')
            ->countBy(fn (CarbonInterface $day) => $day->dayOfWeekIso);

        return array_map(fn (App\Enums\Weekday $day) => [$day->short(), (int) $days->get($day->value, 0)], App\Enums\Weekday::cases());
    }

    /**
     * @return Collection<string, Collection<int, Appointment>>
     */
    #[Computed]
    public function upcoming(): Collection
    {
        return $this->appointments(now()->addDay()->startOfDay(), now()->addDays(6)->endOfDay())
            ->where('status', AppointmentStatus::Scheduled)
            ->limit(12)
            ->get()
            ->groupBy(fn (Appointment $appointment) => $appointment->starts_at->toDateString());
    }

    /**
     * @return Collection<int, Program>
     */
    #[Computed]
    public function renewals(): Collection
    {
        return app(FindPhasesToRenew::class)->handle(Auth::user());
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function withoutPhase(): Collection
    {
        return $this->withoutPhaseQuery()->latest()->limit(self::ATTENTION_LIMIT)->get(['id', 'ulid', 'name', 'created_at']);
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function unassigned(): Collection
    {
        return $this->unassignedQuery()->latest()->limit(self::ATTENTION_LIMIT)->get(['id', 'ulid', 'name', 'created_at']);
    }

    /**
     * @return Collection<int, Workout>
     */
    #[Computed]
    public function emptyWorkouts(): Collection
    {
        return $this->emptyWorkoutsQuery()->with('program.student')->limit(self::ATTENTION_LIMIT)->get();
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function absent(): Collection
    {
        return $this->absentQuery()
            ->withMax('sessions', 'performed_on')
            ->orderBy('sessions_max_performed_on')
            ->limit(self::ATTENTION_LIMIT)
            ->get(['id', 'ulid', 'name']);
    }

    /**
     * @return Collection<int, WorkoutSession>
     */
    #[Computed]
    public function recent(): Collection
    {
        return WorkoutSession::query()
            ->whereIn('student_id', Student::visibleTo(Auth::user())->select('id'))
            ->with('student:id,ulid,name')
            ->latest('performed_on')
            ->latest('id')
            ->limit(6)
            ->get();
    }

    /**
     * @return array{students: int, week: int, unassigned: int, withoutPhase: int, emptyWorkouts: int, absent: int}
     */
    #[Computed]
    public function counts(): array
    {
        return [
            'students' => $this->activeStudents()->count(),
            'unassigned' => $this->unassignedQuery()->count(),
            'withoutPhase' => $this->withoutPhaseQuery()->count(),
            'emptyWorkouts' => $this->emptyWorkoutsQuery()->count(),
            'absent' => $this->absentQuery()->count(),
            'week' => WorkoutSession::query()
                ->whereIn('student_id', Student::visibleTo(Auth::user())->select('id'))
                ->where('status', '!=', SessionStatus::Skipped)
                ->whereBetween('performed_on', [now()->startOfWeek(CarbonInterface::MONDAY)->toDateString(), now()->toDateString()])
                ->count(),
        ];
    }

    public function attentionCount(): int
    {
        return $this->renewals->count() + $this->counts['unassigned'] + $this->counts['withoutPhase'] + $this->counts['emptyWorkouts'] + $this->counts['absent'];
    }

    public function renew(string $ulid, Renew $renew): void
    {
        $program = Program::query()->with('student')->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('update', $program);

        $renewal = $renew->handle($program, author: Auth::user());

        Flux::toast(variant: 'success', text: __(':name: phase cloned, starting :date.', [
            'name' => $program->student?->name,
            'date' => $renewal->starts_on->format('d/m/Y'),
        ]));

        unset($this->renewals, $this->counts);
    }

    public function greeting(): string
    {
        $name = Str::before(Auth::user()->name, ' ');

        return match (true) {
            now()->hour < 12 => __('Good morning, :name', ['name' => $name]),
            now()->hour < 18 => __('Good afternoon, :name', ['name' => $name]),
            default => __('Good evening, :name', ['name' => $name]),
        };
    }

    protected function marked(): void
    {
        unset($this->today);
    }

    /**
     * @return Builder<Appointment>
     */
    private function appointments(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return Appointment::query()
            ->visibleTo(Auth::user())
            ->with(['student', 'trainer:id,name', 'session:id,appointment_id,workout_label,status'])
            ->whereBetween('starts_at', [$from, $to])
            ->orderBy('starts_at');
    }

    /**
     * @return Builder<Student>
     */
    private function activeStudents(): Builder
    {
        return Student::query()->visibleTo(Auth::user())->where('status', StudentStatus::Active);
    }

    /**
     * @return Builder<Student>
     */
    private function unassignedQuery(): Builder
    {
        return $this->activeStudents()->unassigned();
    }

    /**
     * @return Builder<Student>
     */
    private function withoutPhaseQuery(): Builder
    {
        return $this->activeStudents()->withoutPhase();
    }

    /**
     * @return Builder<Workout>
     */
    private function emptyWorkoutsQuery(): Builder
    {
        return Workout::query()
            ->awaitingExercises()
            ->whereHas('program', fn (Builder $program) => $program
                ->whereHas('student', fn (Builder $student) => $student->visibleTo(Auth::user())->where('status', StudentStatus::Active)));
    }

    /**
     * @return Builder<Student>
     */
    private function absentQuery(): Builder
    {
        return $this->activeStudents()->absent();
    }
}; ?>

@php
    $today = $this->today;
    $done = $today->where('status', App\Enums\AppointmentStatus::Done)->count();
    $open = $today->reject(fn ($appointment) => $appointment->status === App\Enums\AppointmentStatus::Canceled);
    $attention = $this->attentionCount();
    $showsTrainers = $this->managesStudents && $this->trainers->count() > 1;
@endphp

<x-aco.page width="wide" :title="$this->greeting()">
    <x-slot:meta>
        <span class="first-letter:uppercase">{{ now()->translatedFormat('l, d \d\e F') }}</span>
    </x-slot:meta>

    <x-slot:actions>
        <flux:button size="sm" icon="calendar-days" :href="route('agenda.index', ['visao' => 'dia'])" wire:navigate>{{ __('Open agenda') }}</flux:button>
        @can('create', App\Models\Student::class)
            <flux:button size="sm" variant="primary" icon="plus" :href="route('students.create')" wire:navigate>{{ __('New student') }}</flux:button>
        @endcan
    </x-slot:actions>

    <livewire:pages::teams.pending-invitations-modal />

    @php
        $next = $this->next;
        $nextWorkout = $this->nextWorkout;
    @endphp

    <div class="mb-10 grid gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,2.2fr)_repeat(3,minmax(0,1fr))]" data-test="dashboard-stats">
        <section class="dark card grid gap-5 p-5 sm:col-span-2 sm:grid-cols-[auto_minmax(0,1fr)] xl:col-span-1" aria-label="{{ __('Today') }}">
            <x-aco.ring :value="$open->isEmpty() ? 0 : $done / $open->count() * 100" :label="__(':done of :total done', ['done' => $done, 'total' => $open->count()])" :stroke="3.4" class="size-28 max-sm:size-24">
                <span class="grid text-center leading-none">
                    <span class="headline text-[2rem]">{{ $done }}/{{ $open->count() }}</span>
                    <span class="mt-1 text-xs text-ink-subtle">{{ __('done') }}</span>
                </span>
            </x-aco.ring>

            <div class="min-w-0 space-y-3">
                <div>
                    <div class="eyebrow">{{ __('Today') }}</div>
                    <p class="mt-0.5 text-[15px] font-semibold text-ink">{{ trans_choice(':count session|:count sessions', $today->count()) }}</p>
                </div>

                @if ($next)
                    <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-4 rounded-xl bg-surface-2 p-4" data-test="dashboard-next">
                        <div class="min-w-0 space-y-3">
                            <div class="flex items-center gap-2">
                                <x-aco.badge :tone="$next->starts_at->lte(now()) ? 'solid' : 'warning'" size="md">
                                    {{ $next->starts_at->lte(now()) ? __('Now') : $next->starts_at->diffForHumans(['parts' => 1]) }}
                                </x-aco.badge>
                                <span class="headline text-xl leading-none">{{ $next->starts_at->format('H:i') }}</span>
                            </div>
                            <div class="flex min-w-0 items-center gap-3">
                                <flux:avatar :name="$next->student?->name" size="sm" circle />
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-semibold text-ink">{{ $next->student?->name }}</div>
                                    @if ($nextWorkout)
                                        <div class="truncate text-[12.5px] text-ink-subtle">{{ $nextWorkout->title() }}</div>
                                    @endif
                                </div>
                            </div>
                            @can('update', $next)
                                <flux:button size="sm" variant="primary" icon="play" :href="route('sessions.create', ['student' => $next->student, 'agenda' => $next->ulid])" wire:navigate>{{ __('Log workout') }}</flux:button>
                            @endcan
                        </div>
                        @if ($nextWorkout && $nextWorkout->items->isNotEmpty())
                            <x-exercise.body-map :activation="app(App\Actions\Programs\SummarizeActivation::class)->handle($nextWorkout->items->map->exercise())" class="h-28 max-sm:hidden" />
                        @endif
                    </div>
                @else
                    <p class="rounded-xl bg-surface-2 p-4 text-sm text-ink-muted">{{ $open->isEmpty() ? __('No sessions today.') : __('No more sessions today.') }}</p>
                @endif
            </div>
        </section>

        <x-aco.stat
            class="card"
            :label="__('Needs you')"
            :value="$attention"
            :tone="$attention > 0 ? 'warning' : null"
            :hint="$attention > 0 ? __('See the list below') : __('All caught up')"
        />
        <x-aco.stat
            class="card"
            :label="__('Active students')"
            :value="$this->counts['students']"
            :hint="trans_choice(':count without a phase|:count without a phase', $this->counts['withoutPhase'])"
            :href="route('students.index')"
        />
        <div class="card flex flex-col px-5 py-4 sm:col-span-2 xl:col-span-1">
            <div class="eyebrow">{{ __('Workouts this week') }}</div>
            <div class="mt-2 headline text-[2.75rem] leading-none">{{ $this->counts['week'] }}</div>
            <x-aco.bars :bars="$this->weekly" :label="__('Workouts per day this week')" class="mt-auto h-14 pt-4" />
        </div>
    </div>

    <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div class="min-w-0 space-y-8">
            <x-aco.section :title="__('Today')" :count="$today->count()">
                <x-slot:actions>
                    @if ($open->isNotEmpty())
                        <x-aco.progress :value="$done / $open->count() * 100" tone="success" :label="__(':done of :total done', ['done' => $done, 'total' => $open->count()])" class="w-24" />
                    @endif
                </x-slot:actions>

                @if ($today->isEmpty())
                    <x-aco.empty-state icon="calendar" :title="__('No sessions today.')" :description="__('Schedule one from the agenda, or use the day to plan phases.')" data-test="dashboard-today-empty">
                        <x-slot:actions>
                            <flux:button size="sm" icon="plus" :href="route('agenda.index', ['visao' => 'dia'])" wire:navigate>{{ __('Schedule') }}</flux:button>
                        </x-slot:actions>
                    </x-aco.empty-state>
                @else
                    <x-aco.rows data-test="dashboard-today">
                        @foreach ($today as $appointment)
                            <x-agenda.session-row :appointment="$appointment" :trainer="$showsTrainers" :class="$next?->is($appointment) ? 'dark bg-surface' : null" wire:key="today-{{ $appointment->ulid }}" />
                        @endforeach
                    </x-aco.rows>
                @endif
            </x-aco.section>

            <x-aco.section :title="__('Next days')">
                @if ($this->upcoming->isEmpty())
                    <p class="text-sm text-ink-subtle">{{ __('Nothing scheduled for the next days.') }}</p>
                @else
                    <x-aco.panel :padding="false">
                        <dl class="divide-y divide-line">
                            @foreach ($this->upcoming as $day => $appointments)
                                @php $date = Illuminate\Support\Facades\Date::parse($day); @endphp
                                <div wire:key="upcoming-{{ $day }}" class="grid gap-x-4 gap-y-1 px-4 py-3 sm:grid-cols-[7rem_minmax(0,1fr)]">
                                    <dt class="text-[13px] font-medium text-ink first-letter:uppercase">
                                        {{ $date->isTomorrow() ? __('Tomorrow') : $date->translatedFormat('D, d/m') }}
                                    </dt>
                                    <dd class="flex flex-wrap gap-x-4 gap-y-1 text-[13px]">
                                        @foreach ($appointments as $appointment)
                                            <span wire:key="upcoming-{{ $appointment->ulid }}" class="whitespace-nowrap">
                                                <span class="tabular-nums text-ink-subtle">{{ $appointment->starts_at->format('H:i') }}</span>
                                                <span class="text-ink-muted">{{ $appointment->student?->name }}</span>
                                            </span>
                                        @endforeach
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </x-aco.panel>
                @endif
            </x-aco.section>
        </div>

        <div class="min-w-0 space-y-8">
            <x-aco.section :title="__('Needs you')" :count="$attention ?: null">
                @if ($attention === 0)
                    <x-aco.empty-state plain icon="check-circle" :title="__('All caught up.')" :description="__('No phase to renew, no student without a plan.')" class="card" />
                @else
                    <x-aco.rows data-test="dashboard-attention">
                        @foreach ($this->renewals->take($this::ATTENTION_LIMIT) as $program)
                            @php $daysLeft = (int) now()->startOfDay()->diffInDays($program->ends_on, false); @endphp
                            <x-aco.row dense :href="route('programs.show', ['student' => $program->student, 'program' => $program])" wire:key="renew-{{ $program->ulid }}">
                                <x-slot:leading><div class="w-22"><x-aco.badge :tone="$daysLeft < 0 ? 'danger' : 'warning'" icon="arrow-path">{{ __('Phase') }}</x-aco.badge></div></x-slot:leading>
                                {{ $program->student?->name }}
                                <x-slot:meta>
                                    {{ $program->name }} ·
                                    {{ match (true) {
                                        $daysLeft < 0 => trans_choice('Ended :count day ago|Ended :count days ago', -$daysLeft),
                                        $daysLeft === 0 => __('Ends today'),
                                        default => trans_choice('Ends in :count day|Ends in :count days', $daysLeft),
                                    } }}
                                </x-slot:meta>
                                @can('update', $program)
                                    <x-slot:trailing>
                                        <flux:button size="xs" wire:click="renew('{{ $program->ulid }}')" wire:aco-confirm.safe="{{ __('Create the next phase of :name with the same workouts?', ['name' => $program->student?->name]) }}" data-confirm-label="{{ __('Clone') }}" data-test="dashboard-renew">{{ __('Clone') }}</flux:button>
                                    </x-slot:trailing>
                                @endcan
                            </x-aco.row>
                        @endforeach

                        @foreach ($this->unassigned as $student)
                            <x-aco.row dense :href="route('students.edit', $student)" wire:key="unassigned-{{ $student->ulid }}">
                                <x-slot:leading><div class="w-22"><x-aco.badge tone="warning" icon="user">{{ __('Responsible') }}</x-aco.badge></div></x-slot:leading>
                                {{ $student->name }}
                                <x-slot:meta>{{ __('No responsible yet: pick who trains them.') }}</x-slot:meta>
                            </x-aco.row>
                        @endforeach

                        @foreach ($this->withoutPhase as $student)
                            <x-aco.row dense :href="route('programs.create', $student)" wire:key="no-phase-{{ $student->ulid }}">
                                <x-slot:leading><div class="w-22"><x-aco.badge tone="info" icon="plus">{{ __('Plan') }}</x-aco.badge></div></x-slot:leading>
                                {{ $student->name }}
                                <x-slot:meta>{{ __('No phase yet: build the first one.') }}</x-slot:meta>
                            </x-aco.row>
                        @endforeach

                        @foreach ($this->emptyWorkouts as $workout)
                            <x-aco.row dense :href="route('workouts.show', ['student' => $workout->program->student, 'program' => $workout->program, 'workout' => $workout])" wire:key="empty-workout-{{ $workout->id }}">
                                <x-slot:leading><div class="w-22"><x-aco.badge icon="queue-list">{{ __('Workout') }}</x-aco.badge></div></x-slot:leading>
                                {{ $workout->program->student?->name }}
                                <x-slot:meta>{{ __(':workout has no exercises yet.', ['workout' => $workout->title()]) }}</x-slot:meta>
                            </x-aco.row>
                        @endforeach

                        @foreach ($this->absent as $student)
                            <x-aco.row dense :href="route('students.show', $student)" wire:key="absent-{{ $student->ulid }}">
                                <x-slot:leading><div class="w-22"><x-aco.badge tone="danger" icon="clock">{{ __('Absent') }}</x-aco.badge></div></x-slot:leading>
                                {{ $student->name }}
                                <x-slot:meta>{{ trans_choice('No workout for :count day|No workout for :count days', (int) Illuminate\Support\Facades\Date::parse($student->sessions_max_performed_on)->diffInDays(now()->startOfDay())) }}</x-slot:meta>
                            </x-aco.row>
                        @endforeach
                    </x-aco.rows>

                    @php
                        $more = array_filter([
                            [$this->renewals->count(), route('students.index', ['atencao' => 'renovar']), __('phases to renew')],
                            [$this->counts['unassigned'], route('students.index', ['atencao' => 'sem-responsavel']), __('students without a responsible')],
                            [$this->counts['withoutPhase'], route('students.index', ['atencao' => 'sem-fase']), __('students without a phase')],
                            [$this->counts['absent'], route('students.index', ['atencao' => 'ausentes']), __('absent students')],
                        ], fn (array $kind) => $kind[0] > $this::ATTENTION_LIMIT);
                    @endphp
                    @if ($more)
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            @foreach ($more as [$total, $href, $what])
                                <flux:link :href="$href" wire:navigate>{{ __('All :count :what', ['count' => $total, 'what' => $what]) }}</flux:link>
                            @endforeach
                        </div>
                    @endif
                @endif
            </x-aco.section>

            <x-aco.section :title="__('Latest workouts')">
                @if ($this->recent->isEmpty())
                    <p class="text-sm text-ink-subtle">{{ __('No workouts logged yet.') }}</p>
                @else
                    <x-aco.rows>
                        @foreach ($this->recent as $session)
                            <x-aco.row dense :href="route('students.show', $session->student).'#historico'" wire:key="recent-{{ $session->ulid }}">
                                <x-slot:leading><x-aco.status-icon :status="$session->status" /></x-slot:leading>
                                {{ $session->student?->name }}
                                <x-slot:meta>
                                    <x-aco.meta :items="[$session->workout_label, $session->status->label(), $session->difficulty ? __('Effort :value/5', ['value' => $session->difficulty->value]) : null]" />
                                </x-slot:meta>
                                <x-slot:trailing>
                                    <span class="text-xs tabular-nums text-ink-subtle">{{ $session->performed_on->isToday() ? __('today') : $session->performed_on->format('d/m') }}</span>
                                </x-slot:trailing>
                            </x-aco.row>
                        @endforeach
                    </x-aco.rows>
                @endif
            </x-aco.section>
        </div>
    </div>
</x-aco.page>
