<?php

use App\Actions\Students\SummarizeHighlights;
use App\Enums\AppointmentStatus;
use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use App\Services\StudentContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use InteractsWithTrainers;

    public Student $student;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student->load(['responsible:id,name', 'profileTemplate:id,name']);
    }

    #[Computed]
    public function context(): StudentContext
    {
        return StudentContext::for($this->student, Auth::user());
    }

    #[Computed]
    public function phase(): ?Program
    {
        return $this->student->currentProgram()?->load('workouts.items');
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function lastByWorkout(): Collection
    {
        return $this->student->sessions()
            ->reorder()
            ->whereIn('workout_id', $this->phase?->workouts->pluck('id') ?? [])
            ->groupBy('workout_id')
            ->selectRaw('workout_id, max(performed_on) as last_on')
            ->pluck('last_on', 'workout_id');
    }

    /**
     * @return array{planned: list<int>, done: list<int>, missed: list<int>, streak: int, adherence: ?int, record: ?array{name: string, max: float, gain: float}}
     */
    #[Computed]
    public function highlights(): array
    {
        return app(SummarizeHighlights::class)->handle($this->student, $this->phase);
    }

    #[Computed]
    public function phasesOnCount(): int
    {
        return $this->student->programs()->where('ends_on', '>=', now()->toDateString())->count();
    }

    /**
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
    $highlights = $this->highlights;
    $today = $this->context->current()['today'];
    $facts = array_values(array_filter([
        $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null,
        $student->responsible === null ? __('No responsible') : ($this->choosesResponsible ? __('With :name', ['name' => $student->responsible->name]) : null),
        $student->profileTemplate?->name,
    ]));
@endphp

<x-aco.page width="wide" :title="$student->name" hero>
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <span class="truncate text-ink-muted">{{ $student->name }}</span>
    </x-slot:context>

    <x-slot:leading>
        <x-aco.ring :value="$highlights['adherence'] ?? 0" :label="__('Frequency :value%', ['value' => $highlights['adherence'] ?? 0])" :stroke="2.4" class="size-22 max-sm:hidden">
            <flux:avatar :name="$student->name" size="xl" circle />
        </x-aco.ring>
    </x-slot:leading>

    <x-slot:stats>
        <x-aco.stat :label="__('This week')" :value="count($highlights['done']).'/'.count($highlights['planned'])">
            <x-aco.week :planned="$highlights['planned']" :done="$highlights['done']" :missed="$highlights['missed']" class="mt-2.5" />
        </x-aco.stat>
        <x-aco.stat :label="__('Streak')" :value="$highlights['streak']" :hint="trans_choice('week in a row|weeks in a row', $highlights['streak'])" />
        <x-aco.stat :label="__('Phase frequency')" :value="$highlights['adherence'] !== null ? $highlights['adherence'].'%' : '—'" :hint="$this->phase?->name ?? __('No phase yet')" />
        <x-aco.stat :label="__('Record')" :value="$highlights['record'] ? Illuminate\Support\Number::format($highlights['record']['max'], maxPrecision: 1).' kg' : '—'" :hint="$highlights['record'] ? $highlights['record']['name'].($highlights['record']['gain'] > 0 ? ' · +'.Illuminate\Support\Number::format($highlights['record']['gain'], maxPrecision: 1).' kg' : '') : __('No loads logged yet')" />
    </x-slot:stats>

    @if ($student->status !== StudentStatus::Active)
        <x-slot:badges>
            <x-aco.status :value="$student->status" data-test="student-status" />
        </x-slot:badges>
    @endif

    <x-slot:meta>
        <span data-test="student-meta">
            <x-aco.meta :items="$facts" />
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
            <flux:button size="sm" variant="primary" icon="clipboard-document-check" :href="route('sessions.create', array_filter(['student' => $student, 'agenda' => $today?->ulid]))" wire:navigate data-test="student-log">{{ __('Log workout') }}</flux:button>
            <flux:button size="sm" icon="calendar" wire:click="$dispatch('new-appointment', { student: '{{ $student->ulid }}' })" data-test="student-schedule">{{ __('Schedule') }}</flux:button>
            <flux:dropdown align="end">
                <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions')" data-test="student-more" />
                <flux:menu>
                    <flux:menu.item icon="plus" :href="route('programs.create', $student)" wire:navigate data-test="program-new">{{ __('New program') }}</flux:menu.item>
                    <flux:menu.item icon="chat-bubble-bottom-center-text" x-on:click="window.location.hash = 'acompanhamento'; $dispatch('aco-new-note')" data-test="student-new-note">{{ __('New note') }}</flux:menu.item>
                    <flux:menu.item icon="pencil" :href="route('students.edit', $student)" wire:navigate data-test="student-edit">{{ __('Edit details') }}</flux:menu.item>
                    <flux:menu.item icon="calendar-days" :href="route('agenda.index')" wire:navigate>{{ __('Open agenda') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </x-slot:actions>
    @endif

    <x-aco.tabs
        :label="__('Student')"
        :live="['acompanhamento']"
        :tabs="[
            'acompanhamento' => [__('Follow-up'), $this->context->actionCount()],
            'fases' => [__('Phases'), $this->phasesOnCount],
            'historico' => __('History'),
            'evolucao' => __('Progress'),
            'dados' => __('Data'),
        ]"
    >
        <x-aco.tab-panel name="acompanhamento" first>
            <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div class="min-w-0 space-y-8">
                    @if ($this->phase)
                        <x-student.phase :program="$this->phase" :student="$student" :last="$this->lastByWorkout" />
                    @endif
                    <livewire:pages::students.follow-up :student="$student" :key="'follow-up-'.$student->ulid" />
                    <livewire:pages::students.tasks-panel :student="$student" :key="'tasks-'.$student->ulid" />
                </div>
                <livewire:pages::students.memory :student="$student" :key="'memory-'.$student->ulid" />
            </div>
        </x-aco.tab-panel>

        <x-aco.tab-panel name="fases">
            <livewire:pages::students.phases-panel :student="$student" :key="'phases-'.$student->ulid" />
        </x-aco.tab-panel>

        <x-aco.tab-panel name="historico">
            <div class="grid items-start gap-8 lg:grid-cols-2">
                <div class="min-w-0 space-y-8">
                    <livewire:pages::students.sessions-panel :student="$student" />

                    @php
                        $attended = $this->past->where('status', AppointmentStatus::Done)->count();
                        $missed = $this->past->where('status', AppointmentStatus::Missed)->count();
                    @endphp
                    <x-aco.section :title="__('Sessions')" :description="__('Last 30 days')" data-test="student-past-sessions">
                        @if ($this->past->isNotEmpty())
                            <x-slot:actions>
                                <x-aco.badge tone="success" size="md">{{ trans_choice(':count attended|:count attended', $attended) }}</x-aco.badge>
                                @if ($missed)
                                    <x-aco.badge tone="danger" size="md">{{ trans_choice(':count missed|:count missed', $missed) }}</x-aco.badge>
                                @endif
                            </x-slot:actions>
                        @endif

                        @if ($this->past->isEmpty())
                            <p class="rounded-lg border border-dashed border-line-strong px-4 py-3 text-sm text-ink-subtle">{{ __('No sessions in the last 30 days.') }}</p>
                        @else
                            <x-aco.rows>
                                @foreach ($this->past as $appointment)
                                    <x-aco.row :href="route('agenda.index', ['visao' => 'dia', 'data' => $appointment->starts_at->toDateString(), 'atendimento' => $appointment->ulid])" wire:key="past-{{ $appointment->ulid }}">
                                        <x-slot:leading><x-aco.date-tile :date="$appointment->starts_at" /></x-slot:leading>
                                        {{ $appointment->status->label() }}
                                        <x-slot:meta>
                                            <x-aco.meta :items="[$appointment->starts_at->format('H:i').'–'.$appointment->ends_at->format('H:i'), $appointment->session?->workout_label]" />
                                        </x-slot:meta>
                                        <x-slot:trailing>
                                            <x-aco.status-icon :status="$appointment->status" />
                                            <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" />
                                        </x-slot:trailing>
                                    </x-aco.row>
                                @endforeach
                            </x-aco.rows>
                        @endif
                    </x-aco.section>
                </div>

                <livewire:pages::students.timeline-panel :student="$student" />
            </div>
        </x-aco.tab-panel>

        <x-aco.tab-panel name="evolucao">
            <livewire:pages::students.progress-panel :student="$student" lazy />
        </x-aco.tab-panel>

        <x-aco.tab-panel name="dados">
            <div class="grid items-start gap-8 lg:grid-cols-2">
                <div class="min-w-0 space-y-8">
                    <x-aco.section :title="__('Details')">
                        @if ($canEdit)
                            <x-slot:actions>
                                <flux:button size="sm" icon="pencil" :href="route('students.edit', $student)" wire:navigate>{{ __('Edit') }}</flux:button>
                            </x-slot:actions>
                        @endif

                        @php
                            $field = 'grid gap-1 px-4 py-3 sm:grid-cols-[9rem_minmax(0,1fr)] sm:gap-4';
                            $link = 'underline-offset-2 hover:underline focus-ring';
                        @endphp
                        <dl class="divide-y divide-line overflow-hidden card text-sm" data-test="student-details">
                            <div class="{{ $field }}">
                                <dt class="text-ink-subtle">{{ __('Goal') }}</dt>
                                <dd class="min-w-0 text-ink">
                                    @if ($student->goals->isNotEmpty())
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($student->goals as $goal)
                                                <x-aco.chip>{{ $goal->label() }}</x-aco.chip>
                                            @endforeach
                                        </div>
                                    @endif
                                    @if (filled($student->goal))
                                        <p @class(['whitespace-pre-line', 'mt-2' => $student->goals->isNotEmpty()])>{{ $student->goal }}</p>
                                    @elseif ($student->goals->isEmpty())
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div class="{{ $field }}">
                                <dt class="text-ink-subtle">{{ __('Phone') }}</dt>
                                <dd class="text-ink">
                                    @if ($student->phone)
                                        <a href="tel:{{ preg_replace('/[^\d+]/', '', $student->phone) }}" class="tabular-nums {{ $link }}">{{ $student->phone }}</a>
                                        @if ($whatsapp = $student->whatsappUrl())
                                            <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
                                            <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="text-ink-muted hover:text-ink {{ $link }}">WhatsApp</a>
                                        @endif
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div class="{{ $field }}">
                                <dt class="text-ink-subtle">{{ __('Birth date') }}</dt>
                                <dd class="tabular-nums text-ink">
                                    @if ($student->birth_date)
                                        {{ $student->birth_date->format('d/m/Y') }}
                                        <span class="text-ink-subtle">· {{ trans_choice(':count year|:count years', $student->age()) }}</span>
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            @if ($this->managesStudents)
                                <div class="{{ $field }}">
                                    <dt class="text-ink-subtle">{{ __('Responsible') }}</dt>
                                    <dd class="text-ink">{{ $student->responsible?->name ?? __('No responsible') }}</dd>
                                </div>
                            @endif
                            <div class="{{ $field }}">
                                <dt class="text-ink-subtle">{{ __('Student since') }}</dt>
                                <dd class="tabular-nums text-ink">{{ $student->created_at->format('d/m/Y') }}</dd>
                            </div>
                        </dl>
                    </x-aco.section>

                    <livewire:pages::students.profile-panel :student="$student" />

                    <livewire:pages::students.access-panel :student="$student" />
                </div>

                <livewire:pages::students.restrictions-panel :student="$student" />
            </div>
        </x-aco.tab-panel>
    </x-aco.tabs>

    <livewire:pages::students.session-drawer :student="$student" />
    <livewire:pages::tasks.task-drawer />
</x-aco.page>
