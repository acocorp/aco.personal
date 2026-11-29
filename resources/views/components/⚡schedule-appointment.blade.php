<?php

use App\Actions\Appointments\FindOverlaps;
use App\Actions\Appointments\ScheduleAppointments;
use App\Enums\StudentStatus;
use App\Models\Appointment;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The "New session" dialog, on any page: the agenda opens it on a day or a clicked
 * half hour, a student's page or row opens it for that student, so scheduling never
 * leaves the page. Opened with the new-appointment event (date, time, student ulid);
 * dispatches appointments-scheduled once done, so the page behind refreshes.
 */
new class extends Component {
    public ?int $studentId = null;

    /** Opened for one student: their name shows instead of the list of students. */
    #[Locked]
    public bool $studentFixed = false;

    public string $date = '';

    public string $time = '07:00';

    public int $minutes = 60;

    public bool $repeat = false;

    public int $weeks = 8;

    public string $notes = '';

    /** @var list<array{when: string, student: string}> */
    public array $overlaps = [];

    #[On('new-appointment')]
    public function start(?string $date = null, ?string $time = null, ?string $student = null): void
    {
        $this->reset('notes', 'overlaps', 'repeat');
        $this->resetValidation();
        $this->studentId = $student ? Student::visibleTo(Auth::user())->where('ulid', $student)->value('id') : null;
        $this->studentFixed = $this->studentId !== null;
        $this->date = $date && strtotime($date) ? Date::parse($date)->toDateString() : now()->toDateString();
        $this->time = $time && preg_match('/^\d{2}:\d{2}$/', $time) ? $time : '07:00';
        $this->minutes = 60;
        $this->weeks = 8;
        unset($this->student);

        Flux::modal('new-appointment')->show();
    }

    /**
     * Active students the personal sees, by name.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function students(): Collection
    {
        return Student::visibleTo(Auth::user())->where('status', StudentStatus::Active)->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentId ? Student::visibleTo(Auth::user())->find($this->studentId, ['id', 'name']) : null;
    }

    public function schedule(bool $confirmed = false): void
    {
        $this->validate([
            'studentId' => ['required', 'integer', Rule::in($this->students->pluck('id')->all())],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'minutes' => ['required', 'integer', 'min:15', 'max:240'],
            'weeks' => ['required', 'integer', 'min:2', 'max:'.ScheduleAppointments::MAX_WEEKS],
            'notes' => ['nullable', 'string', 'max:500'],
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

        $created = app(ScheduleAppointments::class)->handle($student, $startsAt, $this->minutes, $weeks, $this->notes);

        Flux::modal('new-appointment')->close();
        Flux::toast(variant: 'success', text: trans_choice(':count session scheduled.|:count sessions scheduled.', $created->count()));

        $this->reset('overlaps');
        $this->dispatch('appointments-scheduled', date: $this->date, student: $student->ulid);
    }
}; ?>

<div>
    <x-aco.dialog name="new-appointment" :title="__('New session')" focusable>
        <form wire:submit="schedule" class="space-y-5">
            @if ($studentFixed && $this->student)
                <flux:field>
                    <flux:label>{{ __('Student') }}</flux:label>
                    <p class="text-sm font-medium text-ink" data-test="appointment-student-fixed">{{ $this->student->name }}</p>
                    <flux:error name="studentId" />
                </flux:field>
            @else
                <flux:select wire:model="studentId" :label="__('Student')" :placeholder="__('Choose a student')" data-test="appointment-student">
                    @foreach ($this->students as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <div class="grid grid-cols-2 gap-4">
                <x-aco.date-input wire:model="date" :label="__('Date')" required />
                <flux:input wire:model="time" :label="__('Time')" mask="99:99" placeholder="hh:mm" inputmode="numeric" autocomplete="off" required />
            </div>

            <flux:field>
                <flux:label>{{ __('Duration') }}</flux:label>
                <x-aco.stepper wire:model="minutes" :label="__('Duration in minutes')" :min="15" :max="240" :step="15" suffix="min" />
            </flux:field>

            <flux:switch wire:model.live="repeat" :label="__('Repeat every week')" :description="__('Same weekday and time.')" align="left" />

            @if ($repeat)
                <flux:field>
                    <flux:label>{{ __('For how many weeks') }}</flux:label>
                    <x-aco.stepper wire:model="weeks" :label="__('Weeks')" :min="2" :max="App\Actions\Appointments\ScheduleAppointments::MAX_WEEKS" />
                </flux:field>
            @endif

            <flux:input wire:model="notes" :label="__('Note')" :placeholder="__('Optional')" maxlength="500" />

            @if ($overlaps)
                <x-aco.alert tone="warning" :title="__('This time clashes with other sessions')" data-test="appointment-overlaps">
                    <ul class="list-disc ps-4">
                        @foreach (array_slice($overlaps, 0, 5) as $overlap)
                            <li>{{ $overlap['when'] }} · {{ $overlap['student'] }}</li>
                        @endforeach
                    </ul>
                    @if (count($overlaps) > 5)
                        {{ __('and :count more.', ['count' => count($overlaps) - 5]) }}
                    @endif
                </x-aco.alert>
            @endif

            <x-aco.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                @if ($overlaps)
                    <flux:button variant="primary" wire:click="schedule(true)" data-test="appointment-confirm">{{ __('Schedule anyway') }}</flux:button>
                @else
                    <flux:button variant="primary" type="submit" data-test="appointment-save">{{ __('Schedule') }}</flux:button>
                @endif
            </x-aco.form-actions>
        </form>
    </x-aco.dialog>
</div>
