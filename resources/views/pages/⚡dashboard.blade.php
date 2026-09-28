<?php

use App\Actions\Agenda\FindPhasesToRenew;
use App\Actions\Programs\RenewProgram;
use App\Enums\AppointmentStatus;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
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

/**
 * The personal's day: today's sessions to run and mark, what needs them
 * (phases to renew, students without a phase or without training), the next
 * days and the latest logged workouts. Every number links to where it comes from.
 */
new #[Title('Dashboard')] class extends Component {
    use InteractsWithTeamPersonals, MarksAppointments;

    /** Items of each kind in the "needs you" list. */
    public const ATTENTION_LIMIT = 4;

    /**
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function today(): Collection
    {
        return $this->appointments(now()->startOfDay(), now()->endOfDay())->get();
    }

    /**
     * The next six days, by day.
     *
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
     * Active students with no phase at all: their training has not been planned yet.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function withoutPhase(): Collection
    {
        return $this->withoutPhaseQuery()->latest()->limit(self::ATTENTION_LIMIT)->get(['id', 'ulid', 'name', 'created_at']);
    }

    /**
     * Workouts of current or upcoming phases that have no exercises yet.
     *
     * @return Collection<int, Workout>
     */
    #[Computed]
    public function emptyWorkouts(): Collection
    {
        return $this->emptyWorkoutsQuery()->with('program.student')->limit(self::ATTENTION_LIMIT)->get();
    }

    /**
     * Active students who trained before but not lately (Student::ABSENT_AFTER_DAYS), longest absence first.
     *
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
     * Totals behind the lists, which show only the first few of each.
     *
     * @return array{students: int, week: int, withoutPhase: int, emptyWorkouts: int, absent: int}
     */
    #[Computed]
    public function counts(): array
    {
        return [
            'students' => $this->activeStudents()->count(),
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
        return $this->renewals->count() + $this->counts['withoutPhase'] + $this->counts['emptyWorkouts'] + $this->counts['absent'];
    }

    public function renew(string $ulid, RenewProgram $renew): void
    {
        $program = Program::query()->with('student')->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('update', $program);

        $renewal = $renew->handle($program);

        Flux::toast(variant: 'success', text: __(':name: phase renewed from :date.', [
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
            // Whole student: the policy behind the row actions reads its team and personal.
            ->with(['student', 'personal:id,name', 'session:id,appointment_id,workout_label,status'])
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
            ->doesntHave('items')
            ->whereHas('program', fn (Builder $program) => $program
                ->where('ends_on', '>=', now()->toDateString())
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
    $showsPersonals = $this->managesTeam && $this->personals->count() > 1;
@endphp

<x-kronofit.page width="wide" :title="$this->greeting()">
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

    <div class="mb-8 grid grid-cols-2 divide-line overflow-hidden rounded-lg border border-line bg-surface max-lg:[&>*:nth-child(-n+2)]:border-b max-lg:[&>*:nth-child(odd)]:border-e lg:grid-cols-4 lg:divide-x" data-test="dashboard-stats">
        <x-kronofit.stat
            :label="__('Today')"
            :value="$open->count()"
            :hint="$open->isEmpty() ? __('No sessions') : __(':done of :total done', ['done' => $done, 'total' => $open->count()])"
            :href="route('agenda.index', ['visao' => 'dia'])"
        />
        <x-kronofit.stat
            :label="__('Needs you')"
            :value="$attention"
            :tone="$attention > 0 ? 'warning' : null"
            :hint="$attention > 0 ? __('See the list below') : __('All caught up')"
        />
        <x-kronofit.stat
            :label="__('Active students')"
            :value="$this->counts['students']"
            :hint="trans_choice(':count without a phase|:count without a phase', $this->counts['withoutPhase'])"
            :href="route('students.index')"
        />
        <x-kronofit.stat
            :label="__('Workouts this week')"
            :value="$this->counts['week']"
            :hint="__('Logged since Monday')"
        />
    </div>

    <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div class="min-w-0 space-y-8">
            <x-kronofit.section :title="__('Today')" :count="$today->count()">
                <x-slot:actions>
                    @if ($open->isNotEmpty())
                        <x-kronofit.progress :value="$done / $open->count() * 100" tone="success" :label="__(':done of :total done', ['done' => $done, 'total' => $open->count()])" class="w-24" />
                    @endif
                </x-slot:actions>

                @if ($today->isEmpty())
                    <x-kronofit.empty-state icon="calendar" :title="__('No sessions today.')" :description="__('Schedule one from the agenda, or use the day to plan phases.')" data-test="dashboard-today-empty">
                        <x-slot:actions>
                            <flux:button size="sm" icon="plus" :href="route('agenda.index', ['visao' => 'dia'])" wire:navigate>{{ __('Schedule') }}</flux:button>
                        </x-slot:actions>
                    </x-kronofit.empty-state>
                @else
                    <x-kronofit.rows data-test="dashboard-today">
                        @foreach ($today as $appointment)
                            <x-agenda.session-row :appointment="$appointment" :personal="$showsPersonals" wire:key="today-{{ $appointment->ulid }}" />
                        @endforeach
                    </x-kronofit.rows>
                @endif
            </x-kronofit.section>

            <x-kronofit.section :title="__('Next days')">
                @if ($this->upcoming->isEmpty())
                    <p class="text-sm text-ink-subtle">{{ __('Nothing scheduled for the next days.') }}</p>
                @else
                    <x-kronofit.panel :padding="false">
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
                    </x-kronofit.panel>
                @endif
            </x-kronofit.section>
        </div>

        <div class="min-w-0 space-y-8">
            <x-kronofit.section :title="__('Needs you')" :count="$attention ?: null">
                @if ($attention === 0)
                    <x-kronofit.empty-state plain icon="check-circle" :title="__('All caught up.')" :description="__('No phase to renew, no student without a plan.')" class="rounded-lg border border-line bg-surface" />
                @else
                    <x-kronofit.rows data-test="dashboard-attention">
                        @foreach ($this->renewals->take($this::ATTENTION_LIMIT) as $program)
                            @php $daysLeft = (int) now()->startOfDay()->diffInDays($program->ends_on, false); @endphp
                            <x-kronofit.row dense :href="route('programs.show', ['student' => $program->student, 'program' => $program])" wire:key="renew-{{ $program->ulid }}">
                                <x-slot:leading><div class="w-22"><x-kronofit.badge :tone="$daysLeft < 0 ? 'danger' : 'warning'" icon="arrow-path">{{ __('Phase') }}</x-kronofit.badge></div></x-slot:leading>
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
                                        <flux:button size="xs" wire:click="renew('{{ $program->ulid }}')" wire:kf-confirm.safe="{{ __('Create the next phase of :name with the same workouts?', ['name' => $program->student?->name]) }}" data-confirm-label="{{ __('Renew') }}" data-test="dashboard-renew">{{ __('Renew') }}</flux:button>
                                    </x-slot:trailing>
                                @endcan
                            </x-kronofit.row>
                        @endforeach

                        @foreach ($this->withoutPhase as $student)
                            <x-kronofit.row dense :href="route('programs.create', $student)" wire:key="no-phase-{{ $student->ulid }}">
                                <x-slot:leading><div class="w-22"><x-kronofit.badge tone="info" icon="plus">{{ __('Plan') }}</x-kronofit.badge></div></x-slot:leading>
                                {{ $student->name }}
                                <x-slot:meta>{{ __('No phase yet: build the first one.') }}</x-slot:meta>
                            </x-kronofit.row>
                        @endforeach

                        @foreach ($this->emptyWorkouts as $workout)
                            <x-kronofit.row dense :href="route('workouts.show', ['student' => $workout->program->student, 'program' => $workout->program, 'workout' => $workout])" wire:key="empty-workout-{{ $workout->id }}">
                                <x-slot:leading><div class="w-22"><x-kronofit.badge icon="queue-list">{{ __('Workout') }}</x-kronofit.badge></div></x-slot:leading>
                                {{ $workout->program->student?->name }}
                                <x-slot:meta>{{ __(':workout has no exercises yet.', ['workout' => $workout->title()]) }}</x-slot:meta>
                            </x-kronofit.row>
                        @endforeach

                        @foreach ($this->absent as $student)
                            <x-kronofit.row dense :href="route('students.show', $student)" wire:key="absent-{{ $student->ulid }}">
                                <x-slot:leading><div class="w-22"><x-kronofit.badge tone="danger" icon="clock">{{ __('Absent') }}</x-kronofit.badge></div></x-slot:leading>
                                {{ $student->name }}
                                <x-slot:meta>{{ trans_choice('No workout for :count day|No workout for :count days', (int) Illuminate\Support\Facades\Date::parse($student->sessions_max_performed_on)->diffInDays(now()->startOfDay())) }}</x-slot:meta>
                            </x-kronofit.row>
                        @endforeach
                    </x-kronofit.rows>

                    @php
                        $more = array_filter([
                            [$this->renewals->count(), route('students.index', ['atencao' => 'renovar']), __('phases to renew')],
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
            </x-kronofit.section>

            <x-kronofit.section :title="__('Latest workouts')">
                @if ($this->recent->isEmpty())
                    <p class="text-sm text-ink-subtle">{{ __('No workouts logged yet.') }}</p>
                @else
                    <x-kronofit.rows>
                        @foreach ($this->recent as $session)
                            <x-kronofit.row dense :href="route('students.show', $session->student).'#historico'" wire:key="recent-{{ $session->ulid }}">
                                <x-slot:leading><x-kronofit.status-icon :status="$session->status" /></x-slot:leading>
                                {{ $session->student?->name }}
                                <x-slot:meta>
                                    <x-kronofit.meta :items="[$session->workout_label, $session->status->label(), $session->difficulty ? __('Effort :value/5', ['value' => $session->difficulty->value]) : null]" />
                                </x-slot:meta>
                                <x-slot:trailing>
                                    <span class="text-xs tabular-nums text-ink-subtle">{{ $session->performed_on->isToday() ? __('today') : $session->performed_on->format('d/m') }}</span>
                                </x-slot:trailing>
                            </x-kronofit.row>
                        @endforeach
                    </x-kronofit.rows>
                @endif
            </x-kronofit.section>
        </div>
    </div>
</x-kronofit.page>
