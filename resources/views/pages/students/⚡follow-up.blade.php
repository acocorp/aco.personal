<?php

use App\Actions\Programs\RenewProgram;
use App\Enums\AppointmentStatus;
use App\Livewire\Concerns\MarksAppointments;
use App\Models\Appointment;
use App\Models\Student;
use App\Services\StudentContext;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The follow-up tab, the heart of the student's profile: what needs the personal,
 * what the student is doing now and next, their rhythm and what happened lately.
 * Everything comes from StudentContext; "What I need to know" is students.memory.
 */
new class extends Component {
    use MarksAppointments;

    /** Visible entries of each level of "Needs you"; the rest open with "More". */
    public const VISIBLE_ACTIONS = 3;

    public const VISIBLE_ATTENTION = 2;

    #[Locked]
    public Student $student;

    /**
     * Sessions marked here, ulid => status set: shown as done, with an undo, for a few seconds.
     *
     * @var array<string, string>
     */
    public array $resolved = [];

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student;
    }

    #[Computed]
    public function context(): StudentContext
    {
        return StudentContext::for($this->student, Auth::user());
    }

    /**
     * @return Collection<string, Appointment>
     */
    #[Computed]
    public function resolvedAppointments(): Collection
    {
        return $this->resolved === []
            ? collect()
            : $this->student->appointments()->whereIn('ulid', array_keys($this->resolved))->get()->keyBy('ulid');
    }

    public function markAttendance(string $ulid, string $status): void
    {
        abort_unless(in_array($status, [AppointmentStatus::Done->value, AppointmentStatus::Missed->value], true), 422);
        abort_unless($this->student->appointments()->where('ulid', $ulid)->exists(), 404);

        $this->mark($ulid, $status);
        $this->resolved[$ulid] = $status;
        unset($this->resolvedAppointments);
    }

    public function undo(string $ulid): void
    {
        abort_unless(array_key_exists($ulid, $this->resolved), 404);

        unset($this->resolved[$ulid], $this->resolvedAppointments);
        $this->mark($ulid, AppointmentStatus::Scheduled->value);
    }

    public function dismiss(string $ulid): void
    {
        unset($this->resolved[$ulid], $this->resolvedAppointments);
    }

    public function renew(string $ulid, RenewProgram $renew): void
    {
        $program = $this->student->programs()->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('update', $program);

        $renewal = $renew->handle($program, author: Auth::user());

        Flux::toast(variant: 'success', text: __(':name: phase cloned, starting :date.', [
            'name' => $this->student->name,
            'date' => $renewal->starts_on->format('d/m/Y'),
        ]));

        $this->refreshContext();
    }

    #[On('student-history-changed')]
    #[On('student-consent-changed')]
    public function refreshContext(): void
    {
        $this->student->refresh();
        unset($this->context);

        $this->dispatch('kf-tab-count', tab: 'acompanhamento', count: $this->context->actionCount());
    }

    /**
     * The row confirms in place, with an undo, instead of a toast.
     */
    protected function announceMark(Appointment $appointment): void
    {
        //
    }

    protected function marked(): void
    {
        $this->refreshContext();
        $this->dispatch('kf-attention-resolved');
    }
}; ?>

@php
    $context = $this->context;
    $canEdit = $context->canEdit();
    $items = $context->attention();
    $actions = $items->filter(fn ($item) => $item->level === App\Enums\AttentionLevel::Action)->values();
    $attentions = $items->filter(fn ($item) => $item->level === App\Enums\AttentionLevel::Attention)->values();
    $resolvedAppointments = $this->resolvedAppointments;
    $hiddenCount = max(0, $actions->count() - $this::VISIBLE_ACTIONS) + max(0, $attentions->count() - $this::VISIBLE_ATTENTION);
    $onlyFirstSteps = $actions->isEmpty() && $resolvedAppointments->isEmpty() && $attentions->count() === 1 && $attentions->first()->kind === App\Data\AttentionItem::FIRST_STEPS;
    $laterKey = 'kf-first-steps-later:'.$student->ulid;

    $current = $context->current();
    $program = $current['program'];
    $workout = $current['workout'];
    $today = $current['today'];
    // Today's session shows with the next workout; without a workout it heads the list of sessions.
    $sessions = $workout ? $current['next'] : collect([$today])->filter()->concat($current['next']);
    $agendaUrl = fn ($appointment) => route('agenda.index', ['visao' => 'dia', 'data' => $appointment->starts_at->toDateString(), 'atendimento' => $appointment->ulid]);
    $time = fn ($appointment) => $appointment->starts_at->format('H:i').'–'.$appointment->ends_at->format('H:i');
    $phaseStatus = $program?->status();
    $running = in_array($phaseStatus, [App\Enums\ProgramStatus::Active, App\Enums\ProgramStatus::Expiring], true);

    $rhythm = $context->rhythm();
    $attendanceTotal = $rhythm['attended'] + $rhythm['missed'];
    $attendanceRate = $attendanceTotal ? (int) round($rhythm['attended'] / $attendanceTotal * 100) : null;
    $sinceLast = $rhythm['lastOn'] ? App\Support\RelativeDay::daysAgo($rhythm['lastOn']) : null;
    $lastWorkout = match (true) {
        $sinceLast === null => null,
        $sinceLast <= 0 => __('last workout today'),
        $sinceLast === 1 => __('last workout yesterday'),
        default => trans_choice('last workout :count day ago|last workout :count days ago', $sinceLast),
    };

    $recent = $context->recent();
@endphp

<div class="space-y-8" data-test="student-follow-up">
    @if ($items->isNotEmpty() || $resolvedAppointments->isNotEmpty())
        <section
            aria-labelledby="needs-you-{{ $student->ulid }}"
            class="space-y-3"
            x-data="{
                more: false,
                later: false,
                init() {
                    try { this.later = localStorage.getItem('{{ $laterKey }}') === '1'; } catch (e) {}
                },
                dismissSteps() {
                    this.later = true;
                    try { localStorage.setItem('{{ $laterKey }}', '1'); } catch (e) {}
                },
            }"
            @if ($onlyFirstSteps) x-show="! later" @endif
            x-on:kf-attention-resolved.window="$nextTick(() => $el.querySelector('[data-attention-primary]')?.focus())"
            data-test="needs-you"
        >
            <h2 id="needs-you-{{ $student->ulid }}" class="text-sm font-semibold text-ink">{{ __('What needs you') }}</h2>

            @if ($actions->isNotEmpty() || $resolvedAppointments->isNotEmpty())
                <ul role="list" class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface" data-test="needs-you-actions">
                    @foreach ($resolvedAppointments as $ulid => $appointment)
                        <li
                            class="flex items-center gap-3 px-4 py-3 text-sm"
                            wire:key="resolved-{{ $ulid }}"
                            x-data
                            x-init="setTimeout(() => $wire.dismiss('{{ $ulid }}'), 6000)"
                            data-test="attendance-resolved"
                        >
                            <flux:icon.check-circle variant="mini" class="size-4 shrink-0 text-success" />
                            <span class="min-w-0 flex-1 text-ink">
                                {{ ($this->resolved[$ulid] ?? '') === 'done' ? __('Attendance marked') : __('Absence marked') }}
                                <span class="tabular-nums text-ink-subtle">· {{ App\Support\RelativeDay::around($appointment->starts_at) }}, {{ $time($appointment) }}</span>
                            </span>
                            <flux:button size="xs" variant="ghost" wire:click="undo('{{ $ulid }}')" data-test="attendance-undo">{{ __('Undo') }}</flux:button>
                        </li>
                    @endforeach

                    @foreach ($actions as $item)
                        <x-student.attention-item :item="$item" :student="$student" :can-edit="$canEdit" :hidden="$loop->index >= $this::VISIBLE_ACTIONS" wire:key="attention-{{ $item->key }}" />
                    @endforeach
                </ul>
            @endif

            @if ($attentions->isNotEmpty())
                <ul role="list" @class(['space-y-2', 'pt-1' => $actions->isNotEmpty()]) data-test="needs-you-attention">
                    @foreach ($attentions as $item)
                        <x-student.attention-item :item="$item" :student="$student" :can-edit="$canEdit" :hidden="$loop->index >= $this::VISIBLE_ATTENTION" wire:key="attention-{{ $item->key }}" />
                    @endforeach
                </ul>
            @endif

            @if ($hiddenCount > 0)
                <button type="button" x-show="! more" x-on:click="more = true" class="text-sm font-medium text-ink-muted underline-offset-2 hover:text-ink hover:underline focus-ring" data-test="needs-you-more">
                    {{ trans_choice(':count more|:count more', $hiddenCount) }}
                </button>
            @endif
        </section>
    @endif

    <section aria-labelledby="now-{{ $student->ulid }}" class="space-y-4" data-test="now">
        <h2 id="now-{{ $student->ulid }}" class="text-sm font-semibold text-ink">{{ __('Now') }}</h2>

        @if ($program && $workout)
            @php
                $label = match (true) {
                    $today !== null => __('today, :time (session)', ['time' => $today->starts_at->format('H:i')]),
                    $workout->weekday?->value === now()->dayOfWeekIso => __('planned for today'),
                    $workout->weekday !== null => __('planned for :day', ['day' => Illuminate\Support\Str::lower($workout->weekday->label())]),
                    default => __('next in the sequence'),
                };
                $lastRun = $current['lastRun'];
            @endphp
            <div class="rounded-lg border border-line bg-surface p-4" data-test="next-workout">
                <div class="eyebrow">{{ __('Next workout') }} · <span class="normal-case tracking-normal">{{ $label }}</span></div>
                <p class="mt-1.5 text-base font-semibold text-ink">{{ $workout->title() }}</p>
                <p class="mt-0.5 text-sm text-ink-muted">
                    @if ($lastRun)
                        {{ __('Last done: :when', ['when' => App\Support\RelativeDay::inSentence($lastRun->performed_on)]) }}@if ($lastRun->difficulty) · {{ __('effort :value/5', ['value' => $lastRun->difficulty->value]) }}@endif
                    @else
                        {{ __('Not done yet') }}
                    @endif
                </p>
                <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center">
                    @if ($canEdit)
                        <flux:button
                            variant="primary"
                            icon="clipboard-document-check"
                            class="w-full sm:w-auto"
                            :href="route('sessions.create', array_filter(['student' => $student, 'treino' => $workout->id, 'agenda' => $today?->ulid]))"
                            wire:navigate
                            data-test="next-workout-log"
                        >{{ __('Log workout') }}</flux:button>
                    @endif
                    <flux:link :href="route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout])" wire:navigate class="text-sm">
                        {{ __('See exercises') }} <span class="text-ink-subtle">({{ $workout->items_count }})</span>
                    </flux:link>
                </div>
            </div>
        @elseif ($program)
            <p class="text-sm text-ink-subtle">
                {{ __('This phase has no workouts yet.') }}
                @if ($canEdit)
                    <flux:link :href="route('programs.show', ['student' => $student, 'program' => $program])" wire:navigate class="text-sm">{{ __('Add workout') }}</flux:link>
                @endif
            </p>
        @else
            <p class="text-sm text-ink-subtle" data-test="now-no-phase">{{ __('No phase at the moment.') }}</p>
        @endif

        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm" data-test="next-session">
            <flux:icon.calendar variant="micro" class="relative top-0.5 size-3.5 shrink-0 text-ink-subtle" />
            @if ($first = $sessions->first())
                <a href="{{ $agendaUrl($first) }}" wire:navigate class="font-medium text-ink underline-offset-2 hover:underline focus-ring">{{ App\Support\RelativeDay::around($first->starts_at) }} · <span class="tabular-nums">{{ $time($first) }}</span></a>
                @if ($second = $sessions->get(1))
                    <span class="text-ink-subtle">· {{ __('then :when', ['when' => Illuminate\Support\Str::lower(App\Support\RelativeDay::around($second->starts_at)).' '.$second->starts_at->format('H:i')]) }}</span>
                @endif
            @else
                <span class="text-ink-subtle">{{ $workout && $today ? __('No other session scheduled.') : __('No session scheduled.') }}</span>
                @if ($canEdit)
                    <flux:link :href="route('agenda.index', ['aluno' => $student->ulid])" wire:navigate class="text-sm">{{ __('Schedule') }}</flux:link>
                @endif
            @endif
            <flux:link :href="route('agenda.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Open agenda') }}</flux:link>
        </div>

        @if ($program)
            @php
                $length = max(1, $program->lengthInDays());
                $elapsed = min($length, (int) $program->starts_on->diffInDays(now()->startOfDay()) + 1);
            @endphp
            <div class="space-y-2" data-test="now-phase">
                <p class="text-sm">
                    <a href="{{ route('programs.show', ['student' => $student, 'program' => $program]) }}" wire:navigate class="font-medium text-ink underline-offset-2 hover:underline focus-ring">{{ $program->name }}</a>
                    <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
                    <span class="text-ink-subtle">
                        <x-kronofit.meta :items="[
                            $phaseStatus->label(),
                            $program->starts_on->format('d/m').'–'.$program->ends_on->format('d/m'),
                            $running ? __('day :day of :total', ['day' => $elapsed, 'total' => $length]) : null,
                            $phaseStatus === App\Enums\ProgramStatus::Scheduled ? __('starts :date', ['date' => $program->starts_on->format('d/m')]) : null,
                            $phaseStatus === App\Enums\ProgramStatus::Expiring ? ($program->daysLeft() === 0 ? __('ends today') : trans_choice('ends in :count day|ends in :count days', $program->daysLeft())) : null,
                        ]" />
                    </span>
                </p>
                @if ($running)
                    <x-kronofit.progress :value="$elapsed / $length * 100" :tone="$phaseStatus === App\Enums\ProgramStatus::Expiring ? 'warning' : 'neutral'" :label="__('Day :day of :total', ['day' => $elapsed, 'total' => $length])" class="max-w-xs" />
                @endif
            </div>

            @if ($program->workouts->isNotEmpty())
                <x-workout.week :workouts="$program->workouts" :student="$student" :program="$program" :done="$current['doneThisWeek']" />
            @endif
        @endif
    </section>

    <p class="text-sm leading-6 text-ink-muted" data-test="rhythm">
        <span class="font-semibold text-ink">{{ __('Rhythm') }}</span>
        @if ($rhythm['lastOn'] === null)
            <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>{{ __('no workouts logged yet') }}
        @else
            <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span><span class="tabular-nums">{{ trans_choice(':count workout in 30 days|:count workouts in 30 days', $rhythm['workouts']) }}</span>
            @if ($attendanceRate !== null)
                <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span><span @class(['tabular-nums', 'text-warning' => $attendanceRate < 70])>{{ __(':rate% attendance (:attended of :total)', ['rate' => $attendanceRate, 'attended' => $rhythm['attended'], 'total' => $attendanceTotal]) }}</span>
            @endif
            <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span><span @class(['text-danger' => $sinceLast >= App\Models\Student::ABSENT_AFTER_DAYS])>{{ $lastWorkout }}</span>
            @if ($rhythm['effort'] !== null)
                <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span><span class="tabular-nums">{{ __('average effort :value/5', ['value' => Illuminate\Support\Number::format($rhythm['effort'], maxPrecision: 1, locale: app()->getLocale())]) }}</span>
            @endif
        @endif
    </p>

    <section aria-labelledby="recent-{{ $student->ulid }}" class="space-y-3" data-test="recent">
        <h2 id="recent-{{ $student->ulid }}" class="text-sm font-semibold text-ink">{{ __('Recent') }}</h2>

        @if ($recent->isEmpty())
            <p class="text-sm text-ink-subtle">{{ __('Nothing recorded yet.') }}</p>
        @else
            <ol class="space-y-4">
                @foreach ($recent->groupBy(fn ($item) => $item->at->toDateString()) as $day => $dayItems)
                    <li wire:key="recent-day-{{ $day }}">
                        <div class="eyebrow">{{ App\Support\RelativeDay::heading($dayItems->first()->at) }}</div>
                        <ul role="list" class="mt-1.5 space-y-3">
                            @foreach ($dayItems as $item)
                                <x-student.recent-item :item="$item" :student="$student" wire:key="recent-{{ $item->key }}" />
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ol>
        @endif

        <flux:link href="#historico" class="text-sm" data-test="recent-history">{{ __('See the full history') }}</flux:link>
    </section>
</div>
