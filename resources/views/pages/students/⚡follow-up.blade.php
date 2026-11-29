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
    #[On('appointments-scheduled')]
    public function refreshContext(): void
    {
        $this->student->refresh();
        unset($this->context);

        $this->dispatch('aco-tab-count', tab: 'acompanhamento', count: $this->context->actionCount());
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
        $this->dispatch('aco-attention-resolved');
    }
}; ?>

@php
    $context = $this->context;
    $canEdit = $context->canEdit();
    $items = $context->attention();
    $actions = $items->filter(fn ($item) => $item->level === App\Enums\AttentionLevel::Action)->values();
    // First steps are a checklist of their own, above "Needs you".
    $firstSteps = $items->firstWhere('kind', App\Data\AttentionItem::FIRST_STEPS);
    $attentions = $items->filter(fn ($item) => $item->level === App\Enums\AttentionLevel::Attention && $item->kind !== App\Data\AttentionItem::FIRST_STEPS)->values();
    $resolvedAppointments = $this->resolvedAppointments;
    $hiddenCount = max(0, $actions->count() - $this::VISIBLE_ACTIONS) + max(0, $attentions->count() - $this::VISIBLE_ATTENTION);
    $needsYou = $actions->isNotEmpty() || $attentions->isNotEmpty() || $resolvedAppointments->isNotEmpty();
    $laterKey = 'aco-first-steps-later:'.$student->ulid;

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
        $sinceLast <= 0 => __('today'),
        $sinceLast === 1 => __('yesterday'),
        default => trans_choice(':count day ago|:count days ago', $sinceLast),
    };

    $recent = $context->recent();
    $cell = 'min-w-0 bg-surface p-4';
@endphp

<div class="space-y-8" data-test="student-follow-up">
    @if ($firstSteps)
        @php
            // label, then a link (href, navigate) or a Livewire action; the first session opens the dialog in place.
            $steps = [
                'phase' => [__('Build the first workout'), route('programs.create', $student), true, null],
                'session' => [__('Schedule the first session'), null, true, "\$dispatch('new-appointment', { student: '{$student->ulid}' })"],
                'health' => [__('Record health and restrictions'), '#dados', false, null],
            ];
            $stepsDone = count(array_filter($firstSteps->steps));
        @endphp
        <section
            aria-labelledby="first-steps-{{ $student->ulid }}"
            class="overflow-hidden rounded-lg border border-line bg-surface"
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
            x-show="! later"
            data-test="first-steps"
        >
            <div class="flex items-center gap-4 border-b border-line px-4 py-3">
                <div class="min-w-0 flex-1">
                    <h2 id="first-steps-{{ $student->ulid }}" class="text-sm font-semibold text-ink">
                        {{ __('First steps') }}<span class="ms-1.5 font-normal tabular-nums text-ink-subtle">{{ $stepsDone }}/{{ count($steps) }}</span>
                    </h2>
                </div>
                <flux:button size="sm" variant="ghost" x-on:click="dismiss()" data-test="first-steps-later">{{ __('Do it later') }}</flux:button>
            </div>

            <x-aco.rows flush>
                @foreach ($steps as $key => [$label, $href, $navigate, $action])
                    @if ($firstSteps->steps[$key])
                        <x-aco.row wire:key="first-step-{{ $key }}">
                            <x-slot:leading><flux:icon.check-circle variant="mini" class="size-5 text-success" /></x-slot:leading>
                            <span class="font-normal text-ink-subtle line-through decoration-line-strong">{{ $label }}</span>
                        </x-aco.row>
                    @else
                        <x-aco.row :href="$href" :navigate="$navigate" :action="$action" wire:key="first-step-{{ $key }}" data-test="first-step-{{ $key }}">
                            <x-slot:leading><span class="block size-5 rounded-full border-2 border-line-strong"></span></x-slot:leading>
                            {{ $label }}
                            <x-slot:trailing><flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" /></x-slot:trailing>
                        </x-aco.row>
                    @endif
                @endforeach
            </x-aco.rows>
        </section>
    @endif

    @if ($needsYou)
        <section
            aria-labelledby="needs-you-{{ $student->ulid }}"
            class="space-y-3"
            x-data="{ more: false }"
            x-on:aco-attention-resolved.window="$nextTick(() => $el.querySelector('[data-attention-primary]')?.focus())"
            data-test="needs-you"
        >
            <h2 id="needs-you-{{ $student->ulid }}" class="text-sm font-semibold text-ink">{{ __('What needs you') }}</h2>

            {{-- Actions first (coloured icon, buttons), then attention (quiet icon, ghost buttons), on one surface. --}}
            <ul role="list" class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface" data-test="needs-you-list">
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

                @foreach ($attentions as $item)
                    <x-student.attention-item :item="$item" :student="$student" :can-edit="$canEdit" :hidden="$loop->index >= $this::VISIBLE_ATTENTION" wire:key="attention-{{ $item->key }}" />
                @endforeach

                @if ($hiddenCount > 0)
                    {{-- x-if, not x-show: a hidden last item would keep the divider above it. --}}
                    <template x-if="! more">
                        <li>
                            <button type="button" x-on:click="more = true" class="w-full px-4 py-2.5 text-start text-sm font-medium text-ink-muted transition-colors duration-150 ease-fluid hover:bg-hover hover:text-ink focus-ring" data-test="needs-you-more">
                                {{ trans_choice(':count more|:count more', $hiddenCount) }}
                            </button>
                        </li>
                    </template>
                @endif
            </ul>
        </section>
    @endif

    <section aria-labelledby="now-{{ $student->ulid }}" class="space-y-3" data-test="now">
        <h2 id="now-{{ $student->ulid }}" class="text-sm font-semibold text-ink">{{ __('Now') }}</h2>

        {{-- One card: the next workout on top, then phase and next session side by side. --}}
        <div class="overflow-hidden rounded-lg border border-line bg-surface">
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
                <div class="border-b border-line p-4" data-test="next-workout">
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
            @endif

            {{-- The hairline between the cells is the gap over bg-line. --}}
            <div class="grid gap-px bg-line sm:grid-cols-2">
                <div class="{{ $cell }}">
                    <div class="eyebrow">{{ __('Phase') }}</div>
                    @if ($program)
                        @php
                            $length = max(1, $program->lengthInDays());
                            $elapsed = min($length, (int) $program->starts_on->diffInDays(now()->startOfDay()) + 1);
                        @endphp
                        <div data-test="now-phase">
                            <a href="{{ route('programs.show', ['student' => $student, 'program' => $program]) }}" wire:navigate class="mt-1 block truncate text-sm font-semibold text-ink underline-offset-2 hover:underline focus-ring">{{ $program->name }}</a>
                            <p class="mt-0.5 text-xs tabular-nums text-ink-subtle">
                                <x-aco.meta :items="[
                                    $phaseStatus->label(),
                                    $program->starts_on->format('d/m').'–'.$program->ends_on->format('d/m'),
                                    $phaseStatus === App\Enums\ProgramStatus::Scheduled ? __('starts :date', ['date' => $program->starts_on->format('d/m')]) : null,
                                ]" />
                            </p>
                            @if ($running)
                                <x-aco.progress :value="$elapsed / $length * 100" :tone="$phaseStatus === App\Enums\ProgramStatus::Expiring ? 'warning' : 'neutral'" :label="__('Day :day of :total', ['day' => $elapsed, 'total' => $length])" class="mt-3" />
                                <p class="mt-1.5 text-xs tabular-nums text-ink-muted">
                                    <x-aco.meta :items="[
                                        __('day :day of :total', ['day' => $elapsed, 'total' => $length]),
                                        $phaseStatus === App\Enums\ProgramStatus::Expiring ? ($program->daysLeft() === 0 ? __('ends today') : trans_choice('ends in :count day|ends in :count days', $program->daysLeft())) : null,
                                    ]" />
                                </p>
                            @endif
                            @unless ($workout)
                                <p class="mt-2 text-xs text-ink-subtle">
                                    {{ __('This phase has no workouts yet.') }}
                                    @if ($canEdit)
                                        <flux:link :href="route('programs.show', ['student' => $student, 'program' => $program])" wire:navigate class="text-xs">{{ __('Add workout') }}</flux:link>
                                    @endif
                                </p>
                            @endunless
                        </div>
                    @else
                        <p class="mt-1 text-sm text-ink-muted" data-test="now-no-phase">{{ __('No phase at the moment.') }}</p>
                        {{-- The first steps already lead there. --}}
                        @if ($canEdit && ! $firstSteps)
                            <flux:link :href="route('programs.create', $student)" wire:navigate class="mt-1 inline-block text-sm">{{ __('New program') }}</flux:link>
                        @endif
                    @endif
                </div>

                <div class="{{ $cell }}" data-test="next-session">
                    <div class="eyebrow">{{ __('Next session') }}</div>
                    @if ($first = $sessions->first())
                        <a href="{{ $agendaUrl($first) }}" wire:navigate class="mt-1 block text-sm font-semibold text-ink underline-offset-2 hover:underline focus-ring">{{ App\Support\RelativeDay::around($first->starts_at) }} · <span class="tabular-nums">{{ $time($first) }}</span></a>
                        @if ($second = $sessions->get(1))
                            <p class="mt-0.5 text-xs tabular-nums text-ink-subtle">{{ __('then :when', ['when' => Illuminate\Support\Str::lower(App\Support\RelativeDay::around($second->starts_at)).' '.$second->starts_at->format('H:i')]) }}</p>
                        @endif
                    @else
                        <p class="mt-1 text-sm text-ink-muted">{{ $workout && $today ? __('No other session scheduled.') : __('No session scheduled.') }}</p>
                        @if ($canEdit && ! $firstSteps)
                            <flux:button size="xs" variant="ghost" icon="plus" class="-ms-2 mt-1" wire:click="$dispatch('new-appointment', { student: '{{ $student->ulid }}' })" data-test="next-session-schedule">{{ __('Schedule') }}</flux:button>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        @if ($program && $program->workouts->isNotEmpty())
            <x-workout.week :workouts="$program->workouts" :student="$student" :program="$program" :done="$current['doneThisWeek']" />
        @endif
    </section>

    <section aria-labelledby="rhythm-{{ $student->ulid }}" class="space-y-3" data-test="rhythm">
        <h2 id="rhythm-{{ $student->ulid }}" class="text-sm font-semibold text-ink">
            {{ __('Rhythm') }}<span class="ms-1.5 font-normal text-ink-subtle">{{ __('Last 30 days') }}</span>
        </h2>

        @if ($rhythm['lastOn'] === null)
            <p class="rounded-lg border border-dashed border-line-strong px-4 py-3 text-sm text-ink-subtle">{{ __('No workouts logged yet.') }}</p>
        @else
            <div class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line bg-line bg-clip-padding sm:grid-cols-4" data-test="rhythm-stats">
                <x-aco.stat class="bg-surface" :label="__('Workouts')" :value="$rhythm['workouts']" />
                <x-aco.stat
                    class="bg-surface"
                    :label="__('Attendance')"
                    :value="$attendanceRate === null ? '—' : $attendanceRate.'%'"
                    :hint="$attendanceRate === null ? __('No sessions') : __(':attended of :total', ['attended' => $rhythm['attended'], 'total' => $attendanceTotal])"
                    :tone="$attendanceRate !== null && $attendanceRate < 70 ? 'warning' : null"
                />
                <x-aco.stat class="bg-surface" :label="__('Last workout')" :value="$lastWorkout" :tone="$sinceLast >= App\Models\Student::ABSENT_AFTER_DAYS ? 'danger' : null" />
                <x-aco.stat
                    class="bg-surface"
                    :label="__('Average effort')"
                    :value="$rhythm['effort'] === null ? '—' : Illuminate\Support\Number::format($rhythm['effort'], maxPrecision: 1, locale: app()->getLocale()).'/5'"
                />
            </div>
        @endif
    </section>

    <section aria-labelledby="recent-{{ $student->ulid }}" class="space-y-3" data-test="recent">
        <h2 id="recent-{{ $student->ulid }}" class="text-sm font-semibold text-ink">{{ __('Recent') }}</h2>

        @if ($recent->isEmpty())
            <p class="rounded-lg border border-dashed border-line-strong px-4 py-3 text-sm text-ink-subtle">{{ __('Nothing recorded yet.') }}</p>
        @else
            <div class="overflow-hidden rounded-lg border border-line bg-surface">
                <ol class="space-y-5 p-4">
                    @foreach ($recent->groupBy(fn ($item) => $item->at->toDateString()) as $day => $dayItems)
                        <li wire:key="recent-day-{{ $day }}">
                            <div class="eyebrow">{{ App\Support\RelativeDay::heading($dayItems->first()->at) }}</div>
                            {{-- The line runs through the centre of the 28px icons. --}}
                            <ul role="list" class="relative mt-3 space-y-4 before:absolute before:inset-y-3 before:start-[13.5px] before:w-px before:bg-line">
                                @foreach ($dayItems as $item)
                                    <x-student.recent-item :item="$item" :student="$student" wire:key="recent-{{ $item->key }}" />
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ol>
                <div class="border-t border-line px-4 py-2.5">
                    <flux:link href="#historico" class="text-sm" data-test="recent-history">{{ __('See the full history') }}</flux:link>
                </div>
            </div>
        @endif
    </section>
</div>
