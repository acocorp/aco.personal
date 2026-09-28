<?php

use App\Enums\AppointmentStatus;
use App\Enums\ProgramStatus;
use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use App\Services\StudentContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * A student's profile, the personal's operational memory of them. The header says
 * who they are; Follow-up (students.follow-up beside students.memory) says what
 * needs the personal, what the student does now and what happened lately. Training,
 * History, Progress and Details keep their own panels. The logged workout drawer
 * and the consent dialog sit outside the tabs, so any tab can open them.
 */
new class extends Component {
    use InteractsWithTeamPersonals;

    public Student $student;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student->load(['personal:id,name', 'profileTemplate:id,name']);
    }

    #[Computed]
    public function context(): StudentContext
    {
        return StudentContext::for($this->student, Auth::user());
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
     * Sessions of the last 30 days, newest first (History tab).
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

    public function render()
    {
        return $this->view()->title($this->student->name);
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $student);
    $today = $this->context->current()['today'];
    $facts = array_values(array_filter([
        $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null,
        $this->choosesPersonal ? __('With :name', ['name' => $student->personal?->name]) : null,
        $student->profileTemplate?->name,
    ]));
@endphp

<x-kronofit.page width="wide" :title="$student->name">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <span class="truncate text-ink-muted">{{ $student->name }}</span>
    </x-slot:context>

    <x-slot:leading>
        <flux:avatar :name="$student->name" size="lg" class="shrink-0 max-sm:hidden" />
    </x-slot:leading>

    @if ($student->status !== StudentStatus::Active)
        <x-slot:badges>
            <x-kronofit.status :value="$student->status" data-test="student-status" />
        </x-slot:badges>
    @endif

    <x-slot:meta>
        <span data-test="student-meta">
            <x-kronofit.meta :items="$facts" />
            @if ($student->phone)
                @if ($facts !== [])
                    <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
                @endif
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $student->phone) }}" class="tabular-nums whitespace-nowrap hover:text-ink hover:underline focus-ring">{{ $student->phone }}</a>
                @if ($whatsapp = $student->whatsappUrl())
                    <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="hover:text-ink hover:underline focus-ring">WhatsApp</a>
                @endif
            @endif
        </span>
    </x-slot:meta>

    @if ($canEdit)
        <x-slot:actions>
            {{-- Today's session still to log goes with the workout, so saving marks the attendance. --}}
            <flux:button size="sm" variant="primary" icon="clipboard-document-check" :href="route('sessions.create', array_filter(['student' => $student, 'agenda' => $today?->ulid]))" wire:navigate data-test="student-log">{{ __('Log workout') }}</flux:button>
            <flux:button size="sm" icon="calendar" :href="route('agenda.index', ['aluno' => $student->ulid])" wire:navigate data-test="student-schedule">{{ __('Schedule') }}</flux:button>
            <flux:dropdown align="end">
                <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions')" data-test="student-more" />
                <flux:menu>
                    <flux:menu.item icon="plus" :href="route('programs.create', $student)" wire:navigate data-test="program-new">{{ __('New program') }}</flux:menu.item>
                    <flux:menu.item icon="chat-bubble-bottom-center-text" x-on:click="window.location.hash = 'acompanhamento'; $dispatch('kf-new-note')" data-test="student-new-note">{{ __('New note') }}</flux:menu.item>
                    <flux:menu.item icon="pencil" :href="route('students.edit', $student)" wire:navigate data-test="student-edit">{{ __('Edit details') }}</flux:menu.item>
                    <flux:menu.item icon="calendar-days" :href="route('agenda.index')" wire:navigate>{{ __('Open agenda') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </x-slot:actions>
    @endif

    <x-kronofit.tabs
        :label="__('Student')"
        :live="['acompanhamento']"
        :tabs="[
            'acompanhamento' => [__('Follow-up'), $this->context->actionCount()],
            'treinos' => [__('Training'), $this->programs->count()],
            'historico' => __('History'),
            'evolucao' => __('Progress'),
            'dados' => __('Data'),
        ]"
    >
        <x-kronofit.tab-panel name="acompanhamento" first>
            {{-- On phones "What I need to know" follows Recent: the columns stack in this order. --}}
            <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]">
                <livewire:pages::students.follow-up :student="$student" :key="'follow-up-'.$student->ulid" />
                <livewire:pages::students.memory :student="$student" :key="'memory-'.$student->ulid" />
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
            <div class="space-y-8">
                <div class="grid items-start gap-8 xl:grid-cols-2">
                    <livewire:pages::students.sessions-panel :student="$student" />
                    <livewire:pages::students.timeline-panel :student="$student" />
                </div>

                {{-- Moved from the former Agenda tab until the History tab gets its single timeline. --}}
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

        <x-kronofit.tab-panel name="dados">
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

    <livewire:pages::students.session-drawer :student="$student" />
    <livewire:pages::students.consent-dialog :student="$student" />
</x-kronofit.page>
