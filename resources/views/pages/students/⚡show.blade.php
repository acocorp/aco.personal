<?php

use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Student;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

new class extends Component {
    use InteractsWithTeamPersonals;

    public Student $student;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student->load('personal:id,name');
    }

    public function render()
    {
        return $this->view()->title($this->student->name);
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-4">
            <flux:avatar :name="$student->name" size="lg" />

            <div>
                <div class="flex items-center gap-2">
                    <flux:heading size="xl" level="1">{{ $student->name }}</flux:heading>
                    <flux:badge size="sm" :color="$student->status === App\Enums\StudentStatus::Active ? 'lime' : 'zinc'">
                        {{ $student->status->label() }}
                    </flux:badge>
                </div>
                <flux:text>
                    {{ collect([
                        $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null,
                        $student->phone,
                    ])->filter()->implode(' · ') }}
                </flux:text>
            </div>
        </div>

        @can('update', $student)
            <flux:button icon="pencil" :href="route('students.edit', $student)" wire:navigate data-test="student-edit">
                {{ __('Edit') }}
            </flux:button>
        @endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <flux:card class="space-y-1 sm:col-span-2">
            <flux:heading>{{ __('Goal') }}</flux:heading>
            <flux:text>{{ $student->goal ?: __('No goal recorded yet.') }}</flux:text>
        </flux:card>

        @if ($this->managesTeam)
            <flux:card class="space-y-1">
                <flux:heading>{{ __('Personal trainer') }}</flux:heading>
                <flux:text>{{ $student->personal?->name }}</flux:text>
            </flux:card>
        @endif

        <flux:card class="space-y-1">
            <flux:heading>{{ __('Consent (LGPD)') }}</flux:heading>
            <flux:text>
                {{ $student->consent_at ? __('Recorded on :date', ['date' => $student->consent_at->format('d/m/Y')]) : __('Not recorded') }}
            </flux:text>
        </flux:card>
    </div>

    <flux:card class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading>{{ __('Programs') }}</flux:heading>
                <flux:text>{{ __('Workouts with a validity period. Renew when they expire.') }}</flux:text>
            </div>
            @can('update', $student)
                <flux:button size="sm" icon="plus" :href="route('programs.create', $student)" wire:navigate data-test="program-new">{{ __('New program') }}</flux:button>
            @endcan
        </div>

        <div class="space-y-2" data-test="student-programs">
            @forelse ($student->programs()->withCount('workouts')->get() as $program)
                @php($status = $program->status())
                <a
                    href="{{ route('programs.show', ['student' => $student, 'program' => $program]) }}"
                    wire:navigate
                    wire:key="program-{{ $program->ulid }}"
                    class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 p-3 transition hover:border-zinc-300 dark:border-zinc-700 dark:hover:border-zinc-600"
                >
                    <div class="min-w-0">
                        <div class="truncate font-medium">{{ $program->name }}</div>
                        <flux:text class="text-sm">
                            {{ $program->starts_on->format('d/m') }} – {{ $program->ends_on->format('d/m/Y') }}
                            · {{ trans_choice(':count workout|:count workouts', $program->workouts_count) }}
                            @if (in_array($status, [App\Enums\ProgramStatus::Active, App\Enums\ProgramStatus::Expiring], true))
                                · {{ trans_choice(':count day left|:count days left', $program->daysLeft()) }}
                            @endif
                        </flux:text>
                    </div>
                    <flux:badge size="sm" :color="$status->color()">{{ $status->label() }}</flux:badge>
                </a>
            @empty
                <flux:text>{{ __('No programs yet.') }}</flux:text>
            @endforelse
        </div>
    </flux:card>

    <flux:card class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading>{{ __('Next sessions') }}</flux:heading>
            @can('update', $student)
                <flux:button size="sm" icon="plus" :href="route('agenda.index', ['aluno' => $student->ulid])" wire:navigate data-test="student-schedule">{{ __('Schedule') }}</flux:button>
            @endcan
        </div>

        <div class="space-y-1" data-test="student-sessions">
            @forelse ($student->appointments()->where('starts_at', '>=', now()->startOfDay())->where('status', '!=', 'canceled')->limit(5)->get() as $appointment)
                <div wire:key="session-{{ $appointment->ulid }}" class="flex items-center gap-2 text-sm">
                    <x-lab.status-badge :status="$appointment->status" />
                    <span class="capitalize">{{ $appointment->starts_at->translatedFormat('D d/m') }}</span>
                    <span class="tabular-nums text-zinc-500">{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</span>
                </div>
            @empty
                <flux:text>{{ __('No sessions scheduled.') }}</flux:text>
            @endforelse
        </div>
    </flux:card>

    <livewire:pages::students.sessions-panel :student="$student" />

    <livewire:pages::students.restrictions-panel :student="$student" />

    <livewire:pages::students.profile-panel :student="$student" />

    <livewire:pages::students.timeline-panel :student="$student" />
</section>
