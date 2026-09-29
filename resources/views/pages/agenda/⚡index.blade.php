<?php

use App\Actions\Agenda\FindPhasesToRenew;
use App\Actions\Agenda\ListAgendaEvents;
use App\Actions\Appointments\DeleteAppointments;
use App\Actions\Appointments\FindOverlaps;
use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\Programs\RenewProgram;
use App\Data\AgendaEvent;
use App\Enums\AgendaLayer;
use App\Enums\AppointmentStatus;
use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Livewire\Concerns\MarksAppointments;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The personal's agenda: the day (what to run now), the week, the month or a list
 * over any period, with sessions, phases starting and ending and students joining
 * as layers that turn on and off. Phases to renew are flagged on top.
 */
new #[Title('Agenda')] class extends Component {
    use InteractsWithTeamPersonals, MarksAppointments;

    public const MODES = ['dia', 'semana', 'mes', 'lista'];

    /** Longest period the list shows at once, in days. */
    public const MAX_LIST_DAYS = 366;

    /** Height of one hour in the week grid, in pixels. */
    public const HOUR_HEIGHT = 48;

    #[Url(as: 'visao', keep: true)]
    public string $mode = 'semana';

    /** Whether the URL chose the mode; if not, phones start on the day. */
    #[Locked]
    public bool $modeChosen = false;

    /** Any day of the month or week shown, Y-m-d. */
    #[Url(as: 'data', except: '')]
    public string $day = '';

    /** Period of the list, Y-m-d. */
    #[Url(as: 'de', except: '')]
    public string $from = '';

    #[Url(as: 'ate', except: '')]
    public string $to = '';

    /** @var list<string> Layers shown (AgendaLayer values). */
    #[Url(as: 'mostrar')]
    public array $layers = [];

    #[Url(as: 'personal', except: null)]
    public ?int $personalFilter = null;

    // New appointment form.
    public ?int $studentId = null;

    public string $date = '';

    public string $time = '07:00';

    public int $minutes = 60;

    public bool $repeat = false;

    public int $weeks = 8;

    public string $newNotes = '';

    /** @var list<array{when: string, student: string}> */
    public array $overlaps = [];

    // Selected appointment.
    public ?string $selectedUlid = null;

    public string $status = '';

    public string $notes = '';

    public function mount(): void
    {
        $this->modeChosen = request()->query->has('visao');
        $this->mode = in_array($this->mode, self::MODES, true) ? $this->mode : 'semana';
        $this->day = $this->parseDay($this->day)->toDateString();
        $this->from = $this->parseDay($this->from)->toDateString();
        $this->to = $this->parseDay($this->to ?: now()->addDays(30)->toDateString())->toDateString();
        $this->layers = $this->layers === [] ? AgendaLayer::values() : $this->layers;

        if ($ulid = request()->query('aluno')) {
            $student = Student::visibleTo(Auth::user())->where('ulid', $ulid)->first();
            if ($student) {
                $this->create(studentId: $student->id);
            }
        }

        // ?atendimento= opens that session's drawer, e.g. from the student's follow-up.
        if (($ulid = request()->query('atendimento')) && Appointment::visibleTo(Auth::user())->where('ulid', $ulid)->exists()) {
            $this->open((string) $ulid);
        }
    }

    /**
     * First and last day shown. Not #[Computed]: navigating changes it mid-request.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public function period(): array
    {
        $day = $this->parseDay($this->day);

        if ($this->mode === 'dia') {
            return [$day, $day->copy()];
        }

        if ($this->mode === 'mes') {
            $first = $day->copy()->startOfMonth()->startOfWeek(CarbonInterface::MONDAY);

            return [$first, $first->copy()->addDays(41)];
        }

        if ($this->mode === 'lista') {
            $from = $this->parseDay($this->from);
            $to = $this->parseDay($this->to);

            return [$from, $to->lt($from) ? $from : $to->min($from->copy()->addDays(self::MAX_LIST_DAYS - 1))];
        }

        $monday = $day->copy()->startOfWeek(CarbonInterface::MONDAY);

        return [$monday, $monday->copy()->addDays(6)];
    }

    public function periodLabel(): string
    {
        [$start, $end] = $this->period();

        return match ($this->mode) {
            'dia' => $start->translatedFormat('l, d \d\e F \d\e Y'),
            'mes' => $this->parseDay($this->day)->translatedFormat('F \d\e Y'),
            'lista' => $start->format('d/m/Y').' – '.$end->format('d/m/Y'),
            default => $start->translatedFormat('d M').' – '.$end->translatedFormat('d M Y'),
        };
    }

    /**
     * @return Collection<int, AgendaEvent>
     */
    #[Computed]
    public function events(): Collection
    {
        [$start, $end] = $this->period();

        return app(ListAgendaEvents::class)->handle(Auth::user(), $start, $end, $this->activeLayers(), $this->personalScope());
    }

    /**
     * @return Collection<string, Collection<int, AgendaEvent>>
     */
    #[Computed]
    public function eventsByDay(): Collection
    {
        return $this->events->groupBy(fn (AgendaEvent $event) => $event->day->toDateString());
    }

    /**
     * Personal names and the personal filter only help in a team with several personals.
     */
    #[Computed]
    public function showsPersonals(): bool
    {
        return $this->managesTeam && $this->personals->count() > 1;
    }

    /**
     * @return Collection<int, Program>
     */
    #[Computed]
    public function renewals(): Collection
    {
        return app(FindPhasesToRenew::class)->handle(Auth::user(), $this->personalScope());
    }

    /**
     * Hours the week grid spans: 6h to 22h, stretched to fit earlier or later sessions.
     *
     * @return array{0: int, 1: int}
     */
    public function hours(): array
    {
        $timed = $this->events->filter(fn (AgendaEvent $event) => $event->isTimed());

        return [
            (int) min(6, $timed->min(fn (AgendaEvent $event) => $event->startsAt->hour) ?? 6),
            (int) max(22, $timed->max(fn (AgendaEvent $event) => $event->endsAt->hour + ($event->endsAt->minute > 0 ? 1 : 0)) ?? 22),
        ];
    }

    /**
     * Side-by-side lanes for sessions that overlap on one day, like Google Calendar.
     *
     * @param  Collection<int, AgendaEvent>  $events  timed events of one day
     * @return list<array{event: AgendaEvent, lane: int, lanes: int}>
     */
    public function lanes(Collection $events): array
    {
        $placed = [];
        $group = [];
        $laneEnds = [];
        $groupEnd = null;

        $close = function () use (&$placed, &$group, &$laneEnds) {
            foreach ($group as $index) {
                $placed[$index]['lanes'] = count($laneEnds);
            }
            $group = [];
            $laneEnds = [];
        };

        foreach ($events->sortBy(fn (AgendaEvent $event) => $event->startsAt) as $event) {
            if ($groupEnd !== null && $event->startsAt->gte($groupEnd)) {
                $close();
                $groupEnd = null;
            }

            $lane = collect($laneEnds)->search(fn (CarbonInterface $end) => $end->lte($event->startsAt));
            $lane = $lane === false ? count($laneEnds) : $lane;
            $laneEnds[$lane] = $event->endsAt;

            $placed[] = ['event' => $event, 'lane' => $lane, 'lanes' => 1];
            $group[] = array_key_last($placed);
            $groupEnd = $groupEnd === null || $event->endsAt->gt($groupEnd) ? $event->endsAt : $groupEnd;
        }

        $close();

        return $placed;
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function students(): Collection
    {
        return Student::visibleTo(Auth::user())->where('status', StudentStatus::Active)->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function selected(): ?Appointment
    {
        return $this->selectedUlid
            // Full student: the policy needs its team and personal, not just the name.
            ? Appointment::visibleTo(Auth::user())->with(['student', 'session:id,appointment_id,workout_label,status'])->where('ulid', $this->selectedUlid)->first()
            : null;
    }

    public function updatedMode(): void
    {
        $this->mode = in_array($this->mode, self::MODES, true) ? $this->mode : 'semana';
    }

    public function previous(): void
    {
        $this->shift(-1);
    }

    public function next(): void
    {
        $this->shift(1);
    }

    public function today(): void
    {
        $this->day = now()->toDateString();

        if ($this->mode === 'lista') {
            [$start, $end] = $this->period();
            $this->from = now()->toDateString();
            $this->to = now()->addDays((int) $start->diffInDays($end))->toDateString();
        }
    }

    /**
     * Everything on one day, in the list.
     */
    public function showDay(string $day): void
    {
        $this->mode = 'lista';
        $this->day = $this->from = $this->to = $this->parseDay($day)->toDateString();
    }

    /**
     * The list of every phase end that needs renewing.
     */
    public function showRenewals(): void
    {
        $this->mode = 'lista';
        $this->layers = [AgendaLayer::PhaseEnds->value];
        $this->from = ($this->renewals->min('ends_on') ?? now())->toDateString();
        $this->to = now()->addDays(Program::EXPIRING_DAYS)->toDateString();
    }

    public function renewPhase(string $ulid, RenewProgram $renew): void
    {
        $program = Program::query()->with('student')->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('update', $program);

        $renewal = $renew->handle($program, author: Auth::user());

        Flux::toast(variant: 'success', text: __(':name: phase cloned, starting :date.', [
            'name' => $program->student?->name,
            'date' => $renewal->starts_on->format('d/m/Y'),
        ]));

        unset($this->renewals, $this->events, $this->eventsByDay);
    }

    public function create(?string $date = null, ?int $studentId = null, ?string $time = null): void
    {
        $this->reset('newNotes', 'overlaps', 'repeat');
        $this->resetValidation();
        $this->studentId = $studentId;
        $this->date = $date ?? now()->toDateString();
        $this->time = $time && preg_match('/^\d{2}:\d{2}$/', $time) ? $time : '07:00';
        $this->minutes = 60;
        $this->weeks = 8;

        Flux::modal('new-appointment')->show();
    }

    public function schedule(bool $confirmed = false): void
    {
        $this->validate([
            'studentId' => ['required', 'integer', Rule::in($this->students->pluck('id')->all())],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'minutes' => ['required', 'integer', 'min:15', 'max:240'],
            'weeks' => ['required', 'integer', 'min:2', 'max:'.ScheduleAppointments::MAX_WEEKS],
            'newNotes' => ['nullable', 'string', 'max:500'],
        ]);

        $student = Student::findOrFail($this->studentId);
        Gate::authorize('update', $student);

        $startsAt = Date::parse("{$this->date} {$this->time}");
        $weeks = $this->repeat ? $this->weeks : 1;

        if (! $confirmed) {
            $this->overlaps = app(FindOverlaps::class)->handle($student->personal_id, $startsAt, $this->minutes, $weeks)
                ->map(fn (Appointment $appointment) => [
                    'when' => $appointment->starts_at->translatedFormat('D d/m H:i'),
                    'student' => (string) $appointment->student?->name,
                ])
                ->all();

            if ($this->overlaps !== []) {
                return;
            }
        }

        $created = app(ScheduleAppointments::class)->handle($student, $startsAt, $this->minutes, $weeks, $this->newNotes);

        Flux::modal('new-appointment')->close();
        Flux::toast(variant: 'success', text: trans_choice(':count session scheduled.|:count sessions scheduled.', $created->count()));

        if ($this->mode !== 'lista') {
            $this->day = $this->date;
        }
        $this->reset('overlaps');
        unset($this->events, $this->eventsByDay);
    }

    public function open(string $ulid): void
    {
        $this->selectedUlid = $ulid;
        abort_if($this->selected === null, 404);
        Gate::authorize('view', $this->selected);

        $this->status = $this->selected->status->value;
        $this->notes = (string) $this->selected->notes;
        $this->resetValidation();

        Flux::modal('appointment')->show();
    }

    public function saveSelected(): void
    {
        $appointment = $this->selected;
        abort_if($appointment === null, 404);
        Gate::authorize('update', $appointment);

        $this->validate([
            'status' => ['required', Rule::enum(AppointmentStatus::class)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $appointment->update(['status' => $this->status, 'notes' => blank($this->notes) ? null : $this->notes]);

        Flux::modal('appointment')->close();
        unset($this->events, $this->eventsByDay);
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
        $this->saveSelected();
    }

    public function deleteSelected(bool $following = false): void
    {
        $appointment = $this->selected;
        abort_if($appointment === null, 404);
        Gate::authorize('delete', $appointment);

        $count = app(DeleteAppointments::class)->handle($appointment, $following);

        Flux::modal('appointment')->close();
        Flux::toast(variant: 'success', text: trans_choice(':count session removed.|:count sessions removed.', $count));

        $this->selectedUlid = null;
        unset($this->events, $this->eventsByDay);
    }

    protected function marked(): void
    {
        unset($this->events, $this->eventsByDay);
    }

    /**
     * @return list<AgendaLayer>
     */
    private function activeLayers(): array
    {
        return array_values(array_filter(array_map(fn ($value) => AgendaLayer::tryFrom((string) $value), $this->layers)));
    }

    private function personalScope(): ?int
    {
        return $this->managesTeam ? $this->personalFilter : null;
    }

    private function shift(int $direction): void
    {
        if ($this->mode === 'lista') {
            [$start, $end] = $this->period();
            $length = (int) $start->diffInDays($end) + 1;
            $this->from = $start->copy()->addDays($direction * $length)->toDateString();
            $this->to = $end->copy()->addDays($direction * $length)->toDateString();

            return;
        }

        $day = $this->parseDay($this->day);

        $this->day = (match ($this->mode) {
            'mes' => $day->copy()->startOfMonth()->addMonthsNoOverflow($direction),
            'dia' => $day->copy()->addDays($direction),
            default => $day->copy()->addWeeks($direction),
        })->toDateString();
    }

    private function parseDay(string $date): CarbonInterface
    {
        try {
            return ($date === '' ? now() : Date::parse($date))->copy()->startOfDay();
        } catch (Throwable) {
            return now()->startOfDay();
        }
    }
}; ?>

@php
    [$periodStart, $periodEnd] = $this->period();
    // Phones start on the day, unless the URL chose a view.
    $phoneDefault = $modeChosen ? '' : "if (window.matchMedia('(max-width: 639px)').matches) \$wire.set('mode', 'dia')";
@endphp

<x-kronofit.page :title="__('Agenda')" x-data :x-init="$phoneDefault">
    <x-slot:meta>
        <span class="first-letter:uppercase" data-test="agenda-period">{{ $this->periodLabel() }}</span>
    </x-slot:meta>

    <x-slot:actions>
        @if ($this->showsPersonals)
            <flux:select wire:model.live="personalFilter" size="sm" class="max-w-44" :aria-label="__('Personal trainer')">
                <flux:select.option value="">{{ __('All personals') }}</flux:select.option>
                @foreach ($this->personals as $personal)
                    <flux:select.option :value="$personal->id">{{ $personal->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif

        <flux:button size="sm" variant="primary" icon="plus" wire:click="create('{{ $mode === 'lista' ? now()->toDateString() : $day }}')" data-test="appointment-new">{{ __('New session') }}</flux:button>
    </x-slot:actions>

    <div class="space-y-4">
        @if ($this->renewals->isNotEmpty())
            <x-kronofit.alert tone="warning" :title="trans_choice(':count phase to renew|:count phases to renew', $this->renewals->count())" data-test="agenda-renewals">
                <ul class="mt-2 divide-y divide-amber-500/15">
                    @foreach ($this->renewals->take(5) as $program)
                        @php
                            $daysLeft = (int) now()->startOfDay()->diffInDays($program->ends_on, false);
                        @endphp
                        <li wire:key="renew-{{ $program->ulid }}" class="flex flex-wrap items-center justify-between gap-2 py-1.5" data-test="agenda-renewal">
                            <span class="min-w-0">
                                <span class="font-medium text-ink">{{ $program->student?->name }}</span>
                                <span>· {{ $program->name }} ·</span>
                                <span @class(['font-medium', 'text-danger' => $daysLeft < 0, 'text-warning' => $daysLeft >= 0])>
                                    {{ match (true) {
                                        $daysLeft < 0 => trans_choice('Ended :count day ago|Ended :count days ago', -$daysLeft),
                                        $daysLeft === 0 => __('Ends today'),
                                        default => trans_choice('Ends in :count day|Ends in :count days', $daysLeft),
                                    } }}
                                </span>
                            </span>
                            <span class="flex gap-1">
                                <flux:button size="xs" variant="ghost" :href="route('programs.show', ['student' => $program->student, 'program' => $program])" wire:navigate>{{ __('See phase') }}</flux:button>
                                @can('update', $program)
                                    <flux:button size="xs" icon="document-duplicate" wire:click="renewPhase('{{ $program->ulid }}')" wire:kf-confirm.safe="{{ __('Create the next phase of :name with the same workouts?', ['name' => $program->student?->name]) }}" data-confirm-label="{{ __('Clone') }}" data-test="agenda-renew">{{ __('Clone') }}</flux:button>
                                @endcan
                            </span>
                        </li>
                    @endforeach
                </ul>

                @if ($this->renewals->count() > 5)
                    <x-slot:actions>
                        <flux:button size="xs" variant="ghost" wire:click="showRenewals">{{ __('See all') }}</flux:button>
                    </x-slot:actions>
                @endif
            </x-kronofit.alert>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <flux:button.group>
                    <flux:button size="sm" icon="chevron-left" wire:click="previous" :aria-label="__('Previous period')" data-test="agenda-previous" />
                    <flux:button size="sm" wire:click="today">{{ __('Today') }}</flux:button>
                    <flux:button size="sm" icon="chevron-right" wire:click="next" :aria-label="__('Next period')" data-test="agenda-next" />
                </flux:button.group>

                <x-kronofit.segmented
                    wire:model.live="mode"
                    :label="__('View')"
                    :options="['dia' => __('Day'), 'semana' => __('Week'), 'mes' => __('Month'), 'lista' => __('List')]"
                />

                <x-kronofit.loading target="previous,next,today,mode,layers,personalFilter,from,to,showDay" />
            </div>

            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ __('Show on the agenda') }}">
                @foreach (App\Enums\AgendaLayer::cases() as $layer)
                    <x-kronofit.filter-chip as="checkbox" wire:model.live="layers" value="{{ $layer->value }}" wire:key="layer-{{ $layer->value }}" data-test="layer-{{ $layer->value }}">
                        <x-agenda.dot :layer="$layer" />
                        {{ $layer->label() }}
                    </x-kronofit.filter-chip>
                @endforeach
            </div>
        </div>

        <div wire:loading.class="opacity-60" wire:target="previous,next,today,mode,layers,personalFilter,from,to,showDay" class="transition-opacity duration-150">
            @switch($mode)
                @case('dia')
                    @include('pages.agenda.day')
                    @break
                @case('mes')
                    @include('pages.agenda.month')
                    @break
                @case('lista')
                    @include('pages.agenda.list')
                    @break
                @default
                    @include('pages.agenda.week')
            @endswitch
        </div>

        <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-subtle" aria-hidden="true">
            @foreach (App\Enums\AppointmentStatus::cases() as $case)
                <span class="flex items-center gap-1.5"><x-kronofit.status-icon :status="$case" /> {{ $case->label() }}</span>
            @endforeach
        </div>
    </div>

    <x-kronofit.dialog name="new-appointment" :title="__('New session')" focusable>
        <form wire:submit="schedule" class="space-y-5">
            <flux:select wire:model="studentId" :label="__('Student')" :placeholder="__('Choose a student')" data-test="appointment-student">
                @foreach ($this->students as $student)
                    <flux:select.option :value="$student->id">{{ $student->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-2 gap-4">
                <flux:input wire:model="date" :label="__('Date')" type="date" required />
                <flux:input wire:model="time" :label="__('Time')" type="time" required />
            </div>

            <flux:field>
                <flux:label>{{ __('Duration') }}</flux:label>
                <x-kronofit.stepper wire:model="minutes" :label="__('Duration in minutes')" :min="15" :max="240" :step="15" suffix="min" />
            </flux:field>

            <flux:switch wire:model.live="repeat" :label="__('Repeat every week')" :description="__('Same weekday and time.')" align="left" />

            @if ($repeat)
                <flux:field>
                    <flux:label>{{ __('For how many weeks') }}</flux:label>
                    <x-kronofit.stepper wire:model="weeks" :label="__('Weeks')" :min="2" :max="App\Actions\Appointments\ScheduleAppointments::MAX_WEEKS" />
                </flux:field>
            @endif

            <flux:input wire:model="newNotes" :label="__('Note')" :placeholder="__('Optional')" maxlength="500" />

            @if ($overlaps)
                <x-kronofit.alert tone="warning" :title="__('This time clashes with other sessions')" data-test="appointment-overlaps">
                    <ul class="list-disc ps-4">
                        @foreach (array_slice($overlaps, 0, 5) as $overlap)
                            <li>{{ $overlap['when'] }} · {{ $overlap['student'] }}</li>
                        @endforeach
                    </ul>
                    @if (count($overlaps) > 5)
                        {{ __('and :count more.', ['count' => count($overlaps) - 5]) }}
                    @endif
                </x-kronofit.alert>
            @endif

            <x-kronofit.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                @if ($overlaps)
                    <flux:button variant="primary" wire:click="schedule(true)" data-test="appointment-confirm">{{ __('Schedule anyway') }}</flux:button>
                @else
                    <flux:button variant="primary" type="submit" data-test="appointment-save">{{ __('Schedule') }}</flux:button>
                @endif
            </x-kronofit.form-actions>
        </form>
    </x-kronofit.dialog>

    <x-kronofit.drawer name="appointment" size="sm">
        @if ($appointment = $this->selected)
            <x-slot:heading>
                <h2 class="text-base font-semibold text-ink">{{ $appointment->student?->name }}</h2>
                <p class="mt-0.5 text-sm text-ink-muted first-letter:uppercase">
                    {{ $appointment->starts_at->translatedFormat('l, d/m') }} · <span class="tabular-nums">{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</span>
                </p>
            </x-slot:heading>

            <div class="space-y-6">
                <div class="space-y-2">
                    <div class="eyebrow">{{ __('Status') }}</div>
                    <div role="radiogroup" aria-label="{{ __('Status') }}" class="grid grid-cols-2 gap-1.5">
                        @foreach (App\Enums\AppointmentStatus::cases() as $case)
                            <button
                                type="button"
                                role="radio"
                                aria-checked="{{ $status === $case->value ? 'true' : 'false' }}"
                                wire:click="setStatus('{{ $case->value }}')"
                                @class([
                                    'flex h-9 items-center gap-2 rounded-md border px-2.5 text-sm font-medium transition-colors duration-150 ease-fluid focus-ring',
                                    'border-ink bg-selected text-ink' => $status === $case->value,
                                    'border-line text-ink-muted hover:border-line-strong hover:text-ink' => $status !== $case->value,
                                ])
                                data-test="status-{{ $case->value }}"
                            >
                                <x-kronofit.status-icon :status="$case" /> {{ $case->label() }}
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($appointment->session)
                    <div class="flex items-center gap-2 rounded-md border border-line bg-surface-2 px-3 py-2.5 text-sm" data-test="appointment-workout">
                        <x-kronofit.status-icon :status="$appointment->session->status" />
                        <span class="min-w-0 flex-1 truncate text-ink">{{ __('Workout logged: :workout', ['workout' => $appointment->session->workout_label]) }}</span>
                    </div>
                @elseif ($appointment->status !== App\Enums\AppointmentStatus::Canceled && $appointment->starts_at->lte(now()->endOfDay()))
                    @can('update', $appointment)
                        <flux:button icon="clipboard-document-check" variant="primary" class="w-full" :href="route('sessions.create', ['student' => $appointment->student, 'agenda' => $appointment->ulid])" wire:navigate data-test="appointment-log">
                            {{ __('Log workout') }}
                        </flux:button>
                    @endcan
                @endif

                <form wire:submit="saveSelected" class="space-y-3">
                    <flux:textarea wire:model="notes" :label="__('Note')" rows="3" maxlength="500" />
                    <div class="flex justify-end">
                        <flux:button type="submit" size="sm">{{ __('Save note') }}</flux:button>
                    </div>
                </form>

                @if ($appointment->student)
                    <flux:button size="sm" variant="ghost" icon="user" icon:trailing="arrow-right" :href="route('students.show', $appointment->student)" wire:navigate class="-ms-2">{{ __('Open student') }}</flux:button>
                @endif
            </div>

            <x-slot:footer>
                <flux:button
                    size="sm"
                    variant="ghost"
                    icon="trash"
                    wire:click="deleteSelected"
                    wire:kf-confirm="{{ __('Remove this session?') }}"
                    data-confirm-label="{{ __('Remove') }}"
                >{{ __('Remove') }}</flux:button>
                @if ($appointment->series_id)
                    <flux:button
                        size="sm"
                        variant="ghost"
                        wire:click="deleteSelected(true)"
                        wire:kf-confirm="{{ __('Remove this and every later session of the series?') }}"
                        data-confirm-label="{{ __('Remove') }}"
                        data-test="appointment-delete-following"
                    >{{ __('Remove this and following') }}</flux:button>
                @endif
            </x-slot:footer>
        @endif
    </x-kronofit.drawer>
</x-kronofit.page>
