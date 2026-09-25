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

    <livewire:pages::students.restrictions-panel :student="$student" />

    <livewire:pages::students.profile-panel :student="$student" />

    <livewire:pages::students.timeline-panel :student="$student" />
</section>
