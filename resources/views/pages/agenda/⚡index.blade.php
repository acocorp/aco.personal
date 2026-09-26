<?php

use App\Actions\Appointments\DeleteAppointments;
use App\Actions\Appointments\FindOverlaps;
use App\Actions\Appointments\ScheduleAppointments;
use App\Enums\AppointmentStatus;
use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Appointment;
use App\Models\Student;
use Flux\Flux;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Agenda')] class extends Component {
    use InteractsWithTeamPersonals;

    /** Monday of the visible week, Y-m-d. */
    #[Url(as: 'semana', except: '')]
    public string $week = '';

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
        $this->week = $this->monday($this->week)->toDateString();

        if ($ulid = request()->query('aluno')) {
            $student = Student::visibleTo(Auth::user())->where('ulid', $ulid)->first();
            if ($student) {
                $this->create(studentId: $student->id);
            }
        }
    }

    /**
     * Not #[Computed]: the week changes mid-request (previous/next), and a memoized value would go stale.
     */
    public function start(): CarbonInterface
    {
        return $this->monday($this->week);
    }

    /**
     * The week's appointments grouped by day (Y-m-d), Monday first.
     *
     * @return Collection<string, Collection<int, Appointment>>
     */
    #[Computed]
    public function days(): Collection
    {
        $appointments = Appointment::query()
            ->visibleTo(Auth::user())
            ->with(['student:id,ulid,name', 'personal:id,name'])
            ->when($this->managesTeam && $this->personalFilter, fn ($query) => $query->where('personal_id', $this->personalFilter))
            ->where('starts_at', '>=', $this->start())
            ->where('starts_at', '<', $this->start()->copy()->addWeek())
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (Appointment $appointment) => $appointment->starts_at->toDateString());

        return collect(range(0, 6))
            ->mapWithKeys(fn (int $offset) => [$this->start()->copy()->addDays($offset)->toDateString() => $appointments->get($this->start()->copy()->addDays($offset)->toDateString(), collect())]);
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

    public function previousWeek(): void
    {
        $this->week = $this->start()->copy()->subWeek()->toDateString();
    }

    public function nextWeek(): void
    {
        $this->week = $this->start()->copy()->addWeek()->toDateString();
    }

    public function thisWeek(): void
    {
        $this->week = $this->monday('')->toDateString();
    }

    public function create(?string $date = null, ?int $studentId = null): void
    {
        $this->reset('newNotes', 'overlaps', 'repeat');
        $this->resetValidation();
        $this->studentId = $studentId;
        $this->date = $date ?? now()->toDateString();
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

        $this->week = $this->monday($this->date)->toDateString();
        $this->reset('overlaps');
        unset($this->days);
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
        unset($this->days);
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
        unset($this->days);
    }

    private function monday(string $date): CarbonInterface
    {
        try {
            $day = $date === '' ? now() : Date::parse($date);
        } catch (Throwable) {
            $day = now();
        }

        return $day->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
    }
}; ?>

@php($today = now()->toDateString())

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Agenda') }}</flux:heading>
            <flux:subheading>
                {{ $this->start()->translatedFormat('d M') }} – {{ $this->start()->copy()->addDays(6)->translatedFormat('d M Y') }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <flux:button.group>
                <flux:button size="sm" icon="chevron-left" wire:click="previousWeek" :aria-label="__('Previous week')" />
                <flux:button size="sm" wire:click="thisWeek">{{ __('Today') }}</flux:button>
                <flux:button size="sm" icon="chevron-right" wire:click="nextWeek" :aria-label="__('Next week')" />
            </flux:button.group>

            @if ($this->managesTeam)
                <flux:select wire:model.live="personalFilter" size="sm" class="max-w-44">
                    <flux:select.option value="">{{ __('All personals') }}</flux:select.option>
                    @foreach ($this->personals as $personal)
                        <flux:select.option :value="$personal->id">{{ $personal->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:button size="sm" variant="primary" icon="plus" wire:click="create" data-test="appointment-new">{{ __('New session') }}</flux:button>
        </div>
    </div>

    <div class="grid gap-3 lg:grid-cols-7" data-test="agenda-week">
        @foreach ($this->days as $day => $appointments)
            @php($date = Illuminate\Support\Facades\Date::parse($day))
            <div wire:key="day-{{ $day }}" @class([
                'flex flex-col gap-2 rounded-xl border p-2 lg:min-h-40',
                'border-zinc-900 dark:border-zinc-100' => $day === $today,
                'border-zinc-200 dark:border-zinc-700' => $day !== $today,
            ])>
                <div class="flex items-center justify-between px-1">
                    <span class="text-sm font-medium capitalize">{{ $date->translatedFormat('D d/m') }}</span>
                    <flux:button size="xs" variant="ghost" icon="plus" wire:click="create('{{ $day }}')" :aria-label="__('New session on :date', ['date' => $date->format('d/m')])" />
                </div>

                @forelse ($appointments as $appointment)
                    <button
                        type="button"
                        wire:key="appointment-{{ $appointment->ulid }}"
                        wire:click="open('{{ $appointment->ulid }}')"
                        @class([
                            'flex w-full items-start gap-2 rounded-lg bg-zinc-100 p-2 text-left transition hover:bg-zinc-200 dark:bg-zinc-900 dark:hover:bg-zinc-800',
                            'opacity-60' => $appointment->status === App\Enums\AppointmentStatus::Canceled,
                        ])
                        data-test="appointment"
                    >
                        <x-lab.status-badge :status="$appointment->status" class="mt-1" />
                        <span class="min-w-0">
                            <span class="block text-xs tabular-nums text-zinc-500">{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</span>
                            <span @class(['block truncate text-sm font-medium', 'line-through' => $appointment->status === App\Enums\AppointmentStatus::Canceled])>{{ $appointment->student?->name }}</span>
                            @if ($this->managesTeam && ! $personalFilter)
                                <span class="block truncate text-xs text-zinc-500">{{ $appointment->personal?->name }}</span>
                            @endif
                            <span class="sr-only">{{ $appointment->status->label() }}</span>
                        </span>
                    </button>
                @empty
                    <flux:text class="px-1 text-xs lg:hidden">{{ __('Free') }}</flux:text>
                @endforelse
            </div>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-4 text-xs text-zinc-500">
        @foreach (App\Enums\AppointmentStatus::cases() as $case)
            <span class="flex items-center gap-1.5"><x-lab.status-badge :status="$case" /> {{ $case->label() }}</span>
        @endforeach
    </div>

    <flux:modal name="new-appointment" focusable class="w-full max-w-lg">
        <form wire:submit="schedule" class="space-y-5">
            <flux:heading size="lg">{{ __('New session') }}</flux:heading>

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
                <x-lab.number-stepper wire:model="minutes" :label="__('Duration in minutes')" :min="15" :max="240" :step="15" suffix="min" />
            </flux:field>

            <x-lab.toggle-switch wire:model.live="repeat" :label="__('Repeat every week')" :description="__('Same weekday and time.')" />

            @if ($repeat)
                <flux:field>
                    <flux:label>{{ __('For how many weeks') }}</flux:label>
                    <x-lab.number-stepper wire:model="weeks" :label="__('Weeks')" :min="2" :max="App\Actions\Appointments\ScheduleAppointments::MAX_WEEKS" />
                </flux:field>
            @endif

            <flux:input wire:model="newNotes" :label="__('Note')" :placeholder="__('Optional')" maxlength="500" />

            @if ($overlaps)
                <flux:callout icon="exclamation-triangle" color="amber" data-test="appointment-overlaps">
                    <flux:callout.heading>{{ __('This time clashes with other sessions') }}</flux:callout.heading>
                    <flux:callout.text>
                        <ul class="list-disc ps-4">
                            @foreach (array_slice($overlaps, 0, 5) as $overlap)
                                <li>{{ $overlap['when'] }} · {{ $overlap['student'] }}</li>
                            @endforeach
                        </ul>
                        @if (count($overlaps) > 5)
                            {{ __('and :count more.', ['count' => count($overlaps) - 5]) }}
                        @endif
                    </flux:callout.text>
                </flux:callout>
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                @if ($overlaps)
                    <flux:button variant="primary" wire:click="schedule(true)" data-test="appointment-confirm">{{ __('Schedule anyway') }}</flux:button>
                @else
                    <flux:button variant="primary" type="submit" data-test="appointment-save">{{ __('Schedule') }}</flux:button>
                @endif
            </div>
        </form>
    </flux:modal>

    <flux:modal name="appointment" focusable class="w-full max-w-lg">
        @if ($appointment = $this->selected)
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ $appointment->student?->name }}</flux:heading>
                    <flux:subheading class="capitalize">
                        {{ $appointment->starts_at->translatedFormat('l, d/m') }} · {{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}
                    </flux:subheading>
                </div>

                <div role="radiogroup" aria-label="{{ __('Status') }}" class="grid grid-cols-2 gap-2">
                    @foreach (App\Enums\AppointmentStatus::cases() as $case)
                        <button
                            type="button"
                            role="radio"
                            aria-checked="{{ $status === $case->value ? 'true' : 'false' }}"
                            wire:click="setStatus('{{ $case->value }}')"
                            @class([
                                'flex items-center gap-2 rounded-lg border p-3 text-sm font-medium transition',
                                'border-zinc-900 bg-zinc-900 text-white dark:border-zinc-100 dark:bg-zinc-100 dark:text-zinc-900' => $status === $case->value,
                                'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700' => $status !== $case->value,
                            ])
                            data-test="status-{{ $case->value }}"
                        >
                            <x-lab.status-badge :status="$case" /> {{ $case->label() }}
                        </button>
                    @endforeach
                </div>

                @if ($appointment->session)
                    <div class="flex items-center gap-2 rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-900" data-test="appointment-workout">
                        <x-lab.status-badge :status="$appointment->session->status" />
                        <span class="min-w-0 flex-1 truncate">{{ __('Workout logged: :workout', ['workout' => $appointment->session->workout_label]) }}</span>
                    </div>
                @elseif ($appointment->status !== App\Enums\AppointmentStatus::Canceled && $appointment->starts_at->lte(now()->endOfDay()))
                    @can('update', $appointment)
                        <flux:button icon="check-circle" variant="primary" class="w-full" :href="route('sessions.create', ['student' => $appointment->student, 'agenda' => $appointment->ulid])" wire:navigate data-test="appointment-log">
                            {{ __('Log workout') }}
                        </flux:button>
                    @endcan
                @endif

                <form wire:submit="saveSelected" class="space-y-3">
                    <flux:input wire:model="notes" :label="__('Note')" maxlength="500" />
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:link :href="route('students.show', $appointment->student)" wire:navigate class="text-sm">{{ __('Open student') }}</flux:link>
                        <flux:button type="submit" size="sm">{{ __('Save note') }}</flux:button>
                    </div>
                </form>

                <flux:separator />

                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteSelected" wire:confirm="{{ __('Remove this session?') }}">{{ __('Remove') }}</flux:button>
                    @if ($appointment->series_id)
                        <flux:button size="sm" variant="ghost" wire:click="deleteSelected(true)" wire:confirm="{{ __('Remove this and every later session of the series?') }}" data-test="appointment-delete-following">{{ __('Remove this and following') }}</flux:button>
                    @endif
                </div>
            </div>
        @endif
    </flux:modal>
</section>
