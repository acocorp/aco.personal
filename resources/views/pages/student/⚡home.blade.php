<?php

use App\Actions\Sessions\SuggestWorkout;
use App\Enums\AppointmentStatus;
use App\Enums\ProgramStatus;
use App\Enums\SessionStatus;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Scopes\TeamScope;
use App\Models\Student;
use App\Models\Workout;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public const NEXT_SESSIONS = 5;

    #[Computed]
    public function student(): Student
    {
        /** @var Student */
        return auth('student')->user();
    }

    #[Computed]
    public function program(): ?Program
    {
        return $this->student->currentProgram()?->load(['workouts' => fn ($query) => $query->withCount('items')]);
    }

    #[Computed]
    public function today(): ?Workout
    {
        $suggested = $this->program ? app(SuggestWorkout::class)->handle($this->program, now()) : null;

        return $suggested ? $this->program->workouts->firstWhere('id', $suggested->id) : null;
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function doneThisWeek(): array
    {
        if ($this->program === null) {
            return [];
        }

        return $this->student->sessions()->reorder()
            ->whereBetween('performed_on', [now()->startOfWeek(CarbonInterface::MONDAY)->toDateString(), now()->endOfWeek(CarbonInterface::SUNDAY)->toDateString()])
            ->where('status', '!=', SessionStatus::Skipped)
            ->whereNotNull('workout_id')
            ->pluck('workout_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return Appointment::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where('team_id', $this->student->team_id)
            ->where('student_id', $this->student->id)
            ->where('status', AppointmentStatus::Scheduled)
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(self::NEXT_SESSIONS)
            ->get(['id', 'starts_at', 'ends_at']);
    }

    public function render()
    {
        return $this->view()->layout('layouts::student')->title(__('Your workouts'));
    }
}; ?>

@php
    $student = $this->student;
    $program = $this->program;
    $today = $this->today;
    $done = $this->doneThisWeek;
    $firstName = Illuminate\Support\Str::before($student->name, ' ') ?: $student->name;
    $trainer = (string) $student->responsible?->name;
    $letters = $program ? $program->workouts->values()->mapWithKeys(fn ($workout, $index) => [$workout->id => App\Models\ProgramTemplate::letter($index)]) : collect();
@endphp

<div class="space-y-8">
    <header class="space-y-1.5">
        <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]" data-test="student-greeting">{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
        @if ($trainer !== '')
            <p class="text-sm text-ink-muted">{{ __('Your workouts with :trainer.', ['trainer' => $trainer]) }}</p>
        @endif
        @if ($whatsapp = $student->responsible?->whatsappUrl())
            <div class="pt-2">
                <flux:button size="sm" icon="chat-bubble-left-ellipsis" :href="$whatsapp" target="_blank" rel="noopener" data-test="student-trainer-whatsapp">{{ __('Talk to :trainer on WhatsApp', ['trainer' => Illuminate\Support\Str::before($trainer, ' ') ?: $trainer]) }}</flux:button>
            </div>
        @endif
    </header>

    @if ($program === null)
        <x-aco.empty-state
            icon="clipboard-document-list"
            :title="__('Your phase is not ready yet')"
            :description="__(':trainer sets up your workouts, and they show up here.', ['trainer' => $trainer ?: __('Your personal trainer')])"
            data-test="student-no-phase"
        />
    @else
        @if ($today)
            <x-aco.section :title="__('Today\'s workout')">
                <a
                    href="{{ route('student.workout', $today->label) }}"
                    wire:navigate
                    class="flex items-center gap-4 card p-4 transition-colors hover:bg-hover focus-ring"
                    data-test="student-today"
                >
                    <span class="grid size-12 shrink-0 place-items-center rounded-md bg-ink text-lg font-semibold text-canvas" aria-hidden="true">{{ $letters[$today->id] }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-semibold tracking-wide text-ink uppercase">{{ $today->title() }}</span>
                        <span class="mt-0.5 block text-sm text-ink-muted">
                            {{ implode(' · ', array_filter([trans_choice(':count exercise|:count exercises', $today->items_count), $today->days()])) }}
                        </span>
                    </span>
                    @if (in_array($today->id, $done, true))
                        <span class="flex items-center gap-1 text-xs text-success"><flux:icon.check-circle variant="micro" class="size-4" />{{ __('Done this week') }}</span>
                    @endif
                    <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" />
                </a>
            </x-aco.section>
        @endif

        @php
            $status = $program->status();
        @endphp
        <x-aco.section :title="__('Your phase')" data-test="student-phase">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium text-ink">{{ $program->name }}</span>
                    <x-aco.status :value="$status" />
                </div>
                <p class="text-sm tabular-nums text-ink-muted">
                    {{ __('From :start to :end', ['start' => $program->starts_on->format('d/m'), 'end' => $program->ends_on->format('d/m')]) }}
                    @if ($status === ProgramStatus::Expired)
                        · {{ __('Your personal trainer sets up the next one.') }}
                    @endif
                </p>
            </div>

            @if ($program->workouts->isEmpty())
                <p class="text-sm text-ink-subtle">{{ __('The workouts of this phase are on their way.') }}</p>
            @else
                <x-aco.rows data-test="student-workouts">
                    @foreach ($program->workouts as $workout)
                        <x-aco.row :href="route('student.workout', $workout->label)" wire:key="workout-{{ $workout->id }}" data-test="student-workout">
                            <x-slot:leading>
                                <span class="grid size-10 place-items-center rounded-md bg-ink text-sm font-semibold text-canvas" aria-hidden="true">{{ $letters[$workout->id] }}</span>
                            </x-slot:leading>
                            <span class="sr-only">{{ $letters[$workout->id] }} · </span><span class="uppercase tracking-wide">{{ $workout->title() }}</span>
                            <x-slot:meta>{{ implode(' · ', array_filter([trans_choice(':count exercise|:count exercises', $workout->items_count), $workout->days()])) }}</x-slot:meta>
                            <x-slot:trailing>
                                @if (in_array($workout->id, $done, true))
                                    <flux:icon.check-circle variant="micro" class="size-4 text-success" />
                                    <span class="sr-only">{{ __('Done this week') }}</span>
                                @endif
                                <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" />
                            </x-slot:trailing>
                        </x-aco.row>
                    @endforeach
                </x-aco.rows>
            @endif
        </x-aco.section>
    @endif

    @if ($this->sessions->isNotEmpty())
        <x-aco.section :title="__('Next sessions')" data-test="student-sessions">
            <x-aco.rows>
                @foreach ($this->sessions as $appointment)
                    <x-aco.row wire:key="session-{{ $appointment->id }}">
                        <x-slot:leading><x-aco.date-tile :date="$appointment->starts_at" /></x-slot:leading>
                        <span class="tabular-nums">{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</span>
                        <x-slot:meta>
                            <span class="first-letter:uppercase">{{ $appointment->starts_at->isToday() ? __('Today') : ($appointment->starts_at->isTomorrow() ? __('Tomorrow') : $appointment->starts_at->translatedFormat('l')) }}</span>
                        </x-slot:meta>
                    </x-aco.row>
                @endforeach
            </x-aco.rows>
        </x-aco.section>
    @endif
</div>
