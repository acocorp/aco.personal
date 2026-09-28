<?php

use App\Enums\AppointmentStatus;
use App\Enums\ProgramStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use App\Models\WorkoutSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * A student's profile: the phase they train with now and what comes next on
 * top, then their training, history, agenda, progress and details in tabs, so
 * everyday tasks never leave the page.
 */
new class extends Component {
    use InteractsWithTeamPersonals;

    /** The first steps card shows for students signed up within this many days. */
    public const FIRST_STEPS_DAYS = 30;

    public Student $student;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student->load(['personal:id,name', 'profileTemplate:id,name', 'restrictions', 'tags']);
    }

    /**
     * @return Collection<int, Program>
     */
    #[Computed]
    public function programs(): Collection
    {
        return $this->student->programs()->withCount('workouts')->get();
    }

    /**
     * The phase to train with today, with its workouts.
     */
    #[Computed]
    public function phase(): ?Program
    {
        return $this->student->currentProgram()?->load(['workouts' => fn ($query) => $query->withCount('items')]);
    }

    /**
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function upcoming(): Collection
    {
        return $this->student->appointments()
            ->where('starts_at', '>=', now()->startOfDay())
            ->where('status', '!=', AppointmentStatus::Canceled)
            ->with('session:id,appointment_id,workout_label,status')
            ->limit(10)
            ->get();
    }

    /**
     * Sessions of the last 30 days, newest first.
     *
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function past(): Collection
    {
        return $this->student->appointments()
            ->reorder()
            ->whereBetween('starts_at', [now()->subDays(30), now()->startOfDay()])
            ->with('session:id,appointment_id,workout_label,status')
            ->orderByDesc('starts_at')
            ->get();
    }

    /**
     * @return Collection<int, WorkoutSession>
     */
    #[Computed]
    public function latestSessions(): Collection
    {
        return $this->student->sessions()
            ->withCount(['items', 'items as done_count' => fn ($query) => $query->where('done', true)])
            ->limit(3)
            ->get();
    }

    /**
     * What is done of the first steps with a new student, or null when the card
     * should not show: someone who cannot edit, an older student, or all done.
     *
     * @return array{phase: bool, session: bool, health: bool}|null
     */
    #[Computed]
    public function firstSteps(): ?array
    {
        if (! Gate::allows('update', $this->student) || $this->student->created_at->lt(now()->subDays(self::FIRST_STEPS_DAYS))) {
            return null;
        }

        $steps = [
            'phase' => $this->programs->isNotEmpty(),
            'session' => $this->upcoming->isNotEmpty() || $this->past->isNotEmpty(),
            'health' => $this->student->consent_at !== null,
        ];

        return in_array(false, $steps, true) ? $steps : null;
    }

    public function render()
    {
        return $this->view()->title($this->student->name);
    }
}; ?>

@php
    $phase = $this->phase;
    $phaseStatus = $phase?->status();
    $canEdit = auth()->user()->can('update', $student);
    $firstSteps = $this->firstSteps;
    // "Do it later" is remembered per student in this browser; storage may be unavailable.
    $laterKey = 'kf-first-steps-later:'.$student->ulid;
@endphp

<x-kronofit.page :title="$student->name">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <span class="truncate text-ink-muted">{{ $student->name }}</span>
    </x-slot:context>

    <x-slot:leading>
        <flux:avatar :name="$student->name" size="lg" class="shrink-0 max-sm:hidden" />
    </x-slot:leading>

    <x-slot:badges>
        <x-kronofit.status :value="$student->status" />
    </x-slot:badges>

    <x-slot:meta>
        <x-kronofit.meta :items="[
            $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null,
            $this->managesTeam ? __('With :name', ['name' => $student->personal?->name]) : null,
        ]" />
        @if ($student->phone)
            <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
            <a href="tel:{{ preg_replace('/[^\d+]/', '', $student->phone) }}" class="tabular-nums hover:text-ink hover:underline focus-ring">{{ $student->phone }}</a>
            @if ($whatsapp = $student->whatsappUrl())
                <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
                <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="hover:text-ink hover:underline focus-ring">WhatsApp</a>
            @endif
        @endif
    </x-slot:meta>

    @if ($canEdit)
        <x-slot:actions>
            <flux:button size="sm" variant="primary" icon="clipboard-document-check" :href="route('sessions.create', $student)" wire:navigate data-test="student-log">{{ __('Log workout') }}</flux:button>
            <flux:button size="sm" icon="calendar" :href="route('agenda.index', ['aluno' => $student->ulid])" wire:navigate data-test="student-schedule">{{ __('Schedule') }}</flux:button>
            <flux:dropdown align="end">
                <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions')" />
                <flux:menu>
                    <flux:menu.item icon="plus" :href="route('programs.create', $student)" wire:navigate data-test="program-new">{{ __('New program') }}</flux:menu.item>
                    <flux:menu.item icon="pencil" :href="route('students.edit', $student)" wire:navigate data-test="student-edit">{{ __('Edit details') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </x-slot:actions>
    @endif

    <x-kronofit.tabs
        :label="__('Student')"
        :tabs="[
            'resumo' => __('Overview'),
            'treinos' => [__('Training'), $this->programs->count()],
            'historico' => __('History'),
            'agenda' => __('Agenda'),
            'evolucao' => __('Progress'),
            'informacoes' => __('Details'),
        ]"
    >
        <x-kronofit.tab-panel name="resumo" first>
            <div
                @if ($firstSteps)
                    x-data="{
                        later: false,
                        init() {
                            try { this.later = localStorage.getItem('{{ $laterKey }}') === '1'; } catch (e) {}
                        },
                        dismiss() {
                            this.later = true;
                            try { localStorage.setItem('{{ $laterKey }}', '1'); } catch (e) {}
                        },
                    }"
                @endif
                class="space-y-8"
            >
                @if ($firstSteps)
                    <x-student.first-steps :student="$student" :steps="$firstSteps" />
                @endif

                <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div class="space-y-8">
                        {{-- Without a phase, the first steps card already offers to build one. --}}
                        <x-kronofit.section :title="__('Current phase')" :x-show="$firstSteps && ! $phase ? 'later' : null" :x-cloak="$firstSteps && ! $phase">
                            @if ($phase)
                                <x-slot:actions>
                                    <flux:button size="sm" variant="ghost" icon:trailing="arrow-right" :href="route('programs.show', ['student' => $student, 'program' => $phase])" wire:navigate>{{ __('Open phase') }}</flux:button>
                                </x-slot:actions>
                            @endif

                            @if ($phase)
                                @php
                                    $length = max(1, $phase->lengthInDays());
                                    $elapsed = (int) $phase->starts_on->diffInDays(now()->startOfDay()) + 1;
                                @endphp
                                <x-kronofit.panel>
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <a href="{{ route('programs.show', ['student' => $student, 'program' => $phase]) }}" wire:navigate class="text-base font-semibold text-ink hover:underline focus-ring">{{ $phase->name }}</a>
                                                <x-kronofit.status :value="$phaseStatus" />
                                            </div>
                                            <p class="mt-0.5 text-xs tabular-nums text-ink-subtle">
                                                {{ $phase->starts_on->format('d/m/Y') }} – {{ $phase->ends_on->format('d/m/Y') }}
                                                @if (in_array($phaseStatus, [ProgramStatus::Active, ProgramStatus::Expiring], true))
                                                    · {{ trans_choice(':count day left|:count days left', $phase->daysLeft()) }}
                                                @elseif ($phaseStatus === ProgramStatus::Scheduled)
                                                    · {{ __('Starts :date', ['date' => $phase->starts_on->diffForHumans()]) }}
                                                @endif
                                            </p>
                                        </div>
                                        @if (in_array($phaseStatus, [ProgramStatus::Active, ProgramStatus::Expiring], true))
                                            <x-kronofit.progress
                                                :value="min(100, $elapsed / $length * 100)"
                                                :tone="$phaseStatus === ProgramStatus::Expiring ? 'warning' : 'neutral'"
                                                :label="__('Day :day of :total', ['day' => min($elapsed, $length), 'total' => $length])"
                                                class="mt-2 w-32"
                                            />
                                        @endif
                                    </div>

                                    @if ($phase->workouts->isEmpty())
                                        <x-kronofit.empty-state plain icon="queue-list" :title="__('This phase has no workouts yet.')" class="mt-4 rounded-md bg-surface-2">
                                            @if ($canEdit)
                                                <x-slot:actions>
                                                    <flux:button size="sm" icon="plus" :href="route('programs.show', ['student' => $student, 'program' => $phase])" wire:navigate>{{ __('Add workout') }}</flux:button>
                                                </x-slot:actions>
                                            @endif
                                        </x-kronofit.empty-state>
                                    @else
                                        <x-workout.week :workouts="$phase->workouts" :student="$student" :program="$phase" class="mt-4" />
                                    @endif
                                </x-kronofit.panel>
                            @else
                                <x-kronofit.empty-state icon="clipboard-document-list" :title="__('No phase yet.')" :description="__('A phase groups the workouts of a period, each planned for a weekday.')">
                                    @if ($canEdit)
                                        <x-slot:actions>
                                            <flux:button size="sm" variant="primary" icon="plus" :href="route('programs.create', $student)" wire:navigate>{{ __('New program') }}</flux:button>
                                        </x-slot:actions>
                                    @endif
                                </x-kronofit.empty-state>
                            @endif
                        </x-kronofit.section>

                        <x-kronofit.section :title="__('Latest workouts')">
                            <x-slot:actions>
                                <flux:link href="#historico" class="text-sm">{{ __('See the full history') }}</flux:link>
                            </x-slot:actions>

                            @if ($this->latestSessions->isEmpty())
                                <p class="text-sm text-ink-subtle">{{ __('No workouts logged yet.') }}</p>
                            @else
                                <x-kronofit.rows>
                                    @foreach ($this->latestSessions as $session)
                                        <x-kronofit.row dense wire:key="latest-{{ $session->ulid }}">
                                            <x-slot:leading><x-kronofit.status-icon :status="$session->status" /></x-slot:leading>
                                            {{ $session->workout_label }}
                                            <x-slot:meta>
                                                <x-kronofit.meta :items="[
                                                    $session->status->label(),
                                                    $session->items_count ? __(':done of :total exercises', ['done' => $session->done_count, 'total' => $session->items_count]) : null,
                                                    $session->difficulty ? __('Effort :value/5', ['value' => $session->difficulty->value]) : null,
                                                ]" />
                                            </x-slot:meta>
                                            <x-slot:trailing>
                                                <span class="text-xs tabular-nums text-ink-subtle first-letter:uppercase">{{ $session->performed_on->translatedFormat('D d/m') }}</span>
                                            </x-slot:trailing>
                                        </x-kronofit.row>
                                    @endforeach
                                </x-kronofit.rows>
                            @endif
                        </x-kronofit.section>
                    </div>

                    <div class="space-y-8">
                        <x-kronofit.section :title="__('Next sessions')">
                            @if ($canEdit)
                                <x-slot:actions>
                                    <x-kronofit.icon-button icon="plus" :label="__('Schedule')" :href="route('agenda.index', ['aluno' => $student->ulid])" wire:navigate />
                                </x-slot:actions>
                            @endif

                            <ul class="space-y-1.5 text-sm" data-test="student-sessions">
                                @forelse ($this->upcoming->take(5) as $appointment)
                                    <li wire:key="session-{{ $appointment->ulid }}" class="flex items-center gap-2.5">
                                        <x-kronofit.status-icon :status="$appointment->status" />
                                        <span class="w-20 text-ink first-letter:uppercase">{{ $appointment->starts_at->translatedFormat('D d/m') }}</span>
                                        <span class="tabular-nums text-ink-subtle">{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</span>
                                    </li>
                                @empty
                                    <li class="text-ink-subtle">{{ __('No sessions scheduled.') }}</li>
                                @endforelse
                            </ul>
                        </x-kronofit.section>

                        <x-kronofit.section :title="__('Goal')">
                            <p @class(['text-sm', 'text-ink' => $student->goal, 'text-ink-subtle' => ! $student->goal])>{{ $student->goal ?: __('No goal recorded yet.') }}</p>
                        </x-kronofit.section>

                        <x-kronofit.section :title="__('Restrictions')" :count="$student->restrictions->count() ?: null">
                            <x-slot:actions>
                                <flux:link href="#informacoes" class="text-sm">{{ __('Manage') }}</flux:link>
                            </x-slot:actions>

                            @if ($student->restrictions->isEmpty())
                                <p class="text-sm text-ink-subtle">{{ __('No restrictions recorded.') }}</p>
                            @else
                                <ul class="space-y-1.5">
                                    @foreach ($student->restrictions as $restriction)
                                        <li wire:key="overview-restriction-{{ $restriction->id }}" class="flex items-center gap-2 text-sm">
                                            <x-kronofit.status :value="$restriction->severity" />
                                            <span class="truncate text-ink">{{ $restriction->target_name }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </x-kronofit.section>
                    </div>
                </div>
            </div>
        </x-kronofit.tab-panel>

        <x-kronofit.tab-panel name="treinos">
            <x-kronofit.section :title="__('Programs')" :description="__('Workouts with a validity period. Renew when they expire.')">
                @if ($canEdit)
                    <x-slot:actions>
                        <flux:button size="sm" icon="plus" :href="route('programs.create', $student)" wire:navigate>{{ __('New program') }}</flux:button>
                    </x-slot:actions>
                @endif

                @if ($this->programs->isEmpty())
                    <x-kronofit.empty-state icon="clipboard-document-list" :title="__('No programs yet.')" :description="__('A phase groups the workouts of a period, each planned for a weekday.')" />
                @else
                    <x-kronofit.rows data-test="student-programs">
                        @foreach ($this->programs as $program)
                            @php
                                $status = $program->status();
                            @endphp
                            <x-kronofit.row :href="route('programs.show', ['student' => $student, 'program' => $program])" wire:key="program-{{ $program->ulid }}">
                                {{ $program->name }}
                                <x-slot:meta>
                                    <span class="tabular-nums">{{ $program->starts_on->format('d/m') }} – {{ $program->ends_on->format('d/m/Y') }}</span>
                                    · {{ trans_choice(':count workout|:count workouts', $program->workouts_count) }}
                                    @if (in_array($status, [ProgramStatus::Active, ProgramStatus::Expiring], true))
                                        · {{ trans_choice(':count day left|:count days left', $program->daysLeft()) }}
                                    @endif
                                </x-slot:meta>
                                <x-slot:trailing>
                                    <x-kronofit.status :value="$status" />
                                </x-slot:trailing>
                            </x-kronofit.row>
                        @endforeach
                    </x-kronofit.rows>
                @endif
            </x-kronofit.section>
        </x-kronofit.tab-panel>

        <x-kronofit.tab-panel name="historico">
            <div class="grid items-start gap-8 xl:grid-cols-2">
                <livewire:pages::students.sessions-panel :student="$student" />
                <livewire:pages::students.timeline-panel :student="$student" />
            </div>
        </x-kronofit.tab-panel>

        <x-kronofit.tab-panel name="agenda">
            <div class="grid items-start gap-8 lg:grid-cols-2">
                <x-kronofit.section :title="__('Scheduled')" :count="$this->upcoming->count() ?: null">
                    @if ($canEdit)
                        <x-slot:actions>
                            <flux:button size="sm" icon="plus" :href="route('agenda.index', ['aluno' => $student->ulid])" wire:navigate>{{ __('Schedule') }}</flux:button>
                        </x-slot:actions>
                    @endif

                    @if ($this->upcoming->isEmpty())
                        <x-kronofit.empty-state icon="calendar" :title="__('No sessions scheduled.')" />
                    @else
                        <x-kronofit.rows>
                            @foreach ($this->upcoming as $appointment)
                                <x-kronofit.row dense :href="route('agenda.index', ['visao' => 'dia', 'data' => $appointment->starts_at->toDateString()])" wire:key="upcoming-{{ $appointment->ulid }}">
                                    <x-slot:leading><x-kronofit.status-icon :status="$appointment->status" /></x-slot:leading>
                                    <span class="first-letter:uppercase">{{ $appointment->starts_at->translatedFormat('l, d/m') }}</span>
                                    <x-slot:meta><span class="tabular-nums">{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</span></x-slot:meta>
                                </x-kronofit.row>
                            @endforeach
                        </x-kronofit.rows>
                    @endif
                </x-kronofit.section>

                <x-kronofit.section :title="__('Last 30 days')" :description="$this->past->isNotEmpty() ? __(':attended attended, :missed missed', ['attended' => $this->past->where('status', AppointmentStatus::Done)->count(), 'missed' => $this->past->where('status', AppointmentStatus::Missed)->count()]) : null">
                    @if ($this->past->isEmpty())
                        <p class="text-sm text-ink-subtle">{{ __('No sessions in the last 30 days.') }}</p>
                    @else
                        <x-kronofit.rows>
                            @foreach ($this->past as $appointment)
                                <x-kronofit.row dense wire:key="past-{{ $appointment->ulid }}">
                                    <x-slot:leading><x-kronofit.status-icon :status="$appointment->status" /></x-slot:leading>
                                    <span class="first-letter:uppercase">{{ $appointment->starts_at->translatedFormat('D d/m') }}</span>
                                    <x-slot:meta>
                                        <x-kronofit.meta :items="[$appointment->status->label(), $appointment->session ? __('Workout logged: :workout', ['workout' => $appointment->session->workout_label]) : null]" />
                                    </x-slot:meta>
                                    <x-slot:trailing><span class="text-xs tabular-nums text-ink-subtle">{{ $appointment->starts_at->format('H:i') }}</span></x-slot:trailing>
                                </x-kronofit.row>
                            @endforeach
                        </x-kronofit.rows>
                    @endif
                </x-kronofit.section>
            </div>
        </x-kronofit.tab-panel>

        <x-kronofit.tab-panel name="evolucao">
            <livewire:pages::students.progress-panel :student="$student" lazy />
        </x-kronofit.tab-panel>

        <x-kronofit.tab-panel name="informacoes">
            <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div class="space-y-8">
                    <x-kronofit.section :title="__('Details')">
                        @if ($canEdit)
                            <x-slot:actions>
                                <flux:button size="sm" icon="pencil" :href="route('students.edit', $student)" wire:navigate>{{ __('Edit') }}</flux:button>
                            </x-slot:actions>
                        @endif

                        <x-kronofit.panel>
                            <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                                <div class="sm:col-span-2">
                                    <dt class="eyebrow">{{ __('Goal') }}</dt>
                                    <dd class="mt-1 text-ink">{{ $student->goal ?: '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="eyebrow">{{ __('Phone') }}</dt>
                                    <dd class="mt-1 tabular-nums text-ink">{{ $student->phone ?: '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="eyebrow">{{ __('Birth date') }}</dt>
                                    <dd class="mt-1 tabular-nums text-ink">{{ $student->birth_date?->format('d/m/Y') ?? '—' }}</dd>
                                </div>
                                @if ($this->managesTeam)
                                    <div>
                                        <dt class="eyebrow">{{ __('Personal trainer') }}</dt>
                                        <dd class="mt-1 text-ink">{{ $student->personal?->name }}</dd>
                                    </div>
                                @endif
                            </dl>
                        </x-kronofit.panel>
                    </x-kronofit.section>

                    <livewire:pages::students.profile-panel :student="$student" />
                </div>

                <livewire:pages::students.restrictions-panel :student="$student" />
            </div>
        </x-kronofit.tab-panel>
    </x-kronofit.tabs>
</x-kronofit.page>
