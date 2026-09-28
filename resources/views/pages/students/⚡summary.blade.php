<?php

use App\Actions\Students\SummarizeFrequency;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentNote;
use App\Models\WorkoutSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Student details": what a personal needs at hand while planning a phase or a
 * workout. Contacts, past phases and workouts, frequency, restrictions, profile
 * and the latest notes, with a quick note of their own.
 */
new class extends Component {
    /** Weeks shown in the frequency chart. */
    public const WEEKS = 8;

    #[Locked]
    public Student $student;

    /** The phase on screen, highlighted in the phase history. */
    #[Locked]
    public ?int $programId = null;

    public string $note = '';

    public function mount(Student $student, ?Program $program = null): void
    {
        $this->student = $student->loadMissing(['profileTemplate:id,name', 'personal:id,name']);
        $this->programId = $program?->id;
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
     * @return Collection<int, WorkoutSession>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return $this->student->sessions()->limit(5)->get();
    }

    /**
     * @return array{weeks: list<array{start: \Carbon\CarbonInterface, count: int}>, last30: int, attended: int, missed: int}
     */
    #[Computed]
    public function frequency(): array
    {
        return app(SummarizeFrequency::class)->handle($this->student, self::WEEKS);
    }

    /**
     * @return Collection<int, StudentNote>
     */
    #[Computed]
    public function notes(): Collection
    {
        return $this->student->notes()->with('author:id,name')->limit(3)->get();
    }

    #[On('student-history-changed')]
    public function refreshNotes(): void
    {
        $this->student->refresh();
        unset($this->notes);
    }

    public function addNote(): void
    {
        Gate::authorize('update', $this->student);

        $this->validate(['note' => ['required', 'string', 'max:2000']]);

        $this->student->notes()->create([
            'author_id' => Auth::id(),
            'body' => trim($this->note),
        ]);

        $this->reset('note');
        unset($this->notes);
    }
}; ?>

@php
    $frequency = $this->frequency;
@endphp

<div class="text-sm" data-test="student-summary">
    <div class="flex items-center gap-3 pb-3">
        <flux:avatar :name="$student->name" size="sm" />
        <div class="min-w-0">
            <a href="{{ route('students.show', $student) }}" wire:navigate class="block truncate font-medium text-ink hover:underline focus-ring">{{ $student->name }}</a>
            <div class="truncate text-xs text-ink-subtle">
                <x-kronofit.meta :items="[$student->status->label(), $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null]" />
            </div>
        </div>
    </div>

    @if ($student->goal)
        <p class="pb-3 text-xs text-ink-muted"><span class="font-medium text-ink">{{ __('Goal') }}:</span> {{ $student->goal }}</p>
    @endif

    <x-student.summary-section :title="__('Contacts')">
        @if ($student->phone)
            <div class="flex flex-wrap items-center gap-2">
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $student->phone) }}" class="tabular-nums text-ink hover:underline focus-ring">{{ $student->phone }}</a>
                @if ($whatsapp = $student->whatsappUrl())
                    <flux:button size="xs" variant="ghost" icon="chat-bubble-left-right" :href="$whatsapp" target="_blank" rel="noopener">WhatsApp</flux:button>
                @endif
            </div>
        @else
            <p class="text-xs text-ink-subtle">{{ __('No contact yet.') }}</p>
        @endif
    </x-student.summary-section>

    <x-student.summary-section :title="__('Phase history')" :count="$this->programs->count()">
        <ul class="-mx-2 space-y-0.5" data-test="summary-phases">
            @forelse ($this->programs as $program)
                <li wire:key="summary-phase-{{ $program->ulid }}">
                    <a
                        href="{{ route('programs.show', ['student' => $student, 'program' => $program]) }}"
                        wire:navigate
                        @class([
                            'flex items-center justify-between gap-2 rounded-md px-2 py-1.5 transition-colors focus-ring',
                            'bg-selected' => $program->id === $programId,
                            'hover:bg-hover' => $program->id !== $programId,
                        ])
                        @if ($program->id === $programId) aria-current="page" @endif
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-medium text-ink">{{ $program->name }}</span>
                            <span class="block text-xs tabular-nums text-ink-subtle">{{ $program->starts_on->format('d/m/y') }} – {{ $program->ends_on->format('d/m/y') }} · {{ trans_choice(':count workout|:count workouts', $program->workouts_count) }}</span>
                        </span>
                        <x-kronofit.status :value="$program->status()" />
                    </a>
                </li>
            @empty
                <li class="px-2 text-xs text-ink-subtle">{{ __('No programs yet.') }}</li>
            @endforelse
        </ul>
    </x-student.summary-section>

    <x-student.summary-section :title="__('Workout history')">
        <ul class="space-y-1.5" data-test="summary-sessions">
            @forelse ($this->sessions as $session)
                <li wire:key="summary-session-{{ $session->ulid }}" class="flex items-center gap-2">
                    <x-kronofit.status-icon :status="$session->status" />
                    <span class="min-w-0 flex-1 truncate text-ink">{{ $session->workout_label }}</span>
                    <span class="shrink-0 text-xs tabular-nums text-ink-subtle">
                        {{ $session->performed_on->format('d/m') }}@if ($session->difficulty) · {{ $session->difficulty->value }}/5 @endif
                    </span>
                    <span class="sr-only">{{ $session->status->label() }}</span>
                </li>
            @empty
                <li class="text-xs text-ink-subtle">{{ __('No workouts logged yet.') }}</li>
            @endforelse
        </ul>
    </x-student.summary-section>

    <x-student.summary-section :title="__('Frequency')">
        <div class="space-y-3" data-test="summary-frequency">
            <x-kronofit.bars
                class="h-16"
                :label="trans_choice(':count workout in the last 30 days.|:count workouts in the last 30 days.', $frequency['last30'])"
                :bars="array_map(fn ($week) => [__('Week of :date', ['date' => $week['start']->format('d/m')]), $week['count']], $frequency['weeks'])"
                :from="trans_choice(':count week ago|:count weeks ago', $this::WEEKS - 1)"
                :to="__('This week')"
            />
            <p class="text-xs text-ink-muted">
                {{ trans_choice(':count workout in the last 30 days.|:count workouts in the last 30 days.', $frequency['last30']) }}
                @if ($frequency['attended'] + $frequency['missed'] > 0)
                    <br>{{ __('Attendance: :attended of :total sessions (:rate%).', [
                        'attended' => $frequency['attended'],
                        'total' => $frequency['attended'] + $frequency['missed'],
                        'rate' => (int) round($frequency['attended'] / ($frequency['attended'] + $frequency['missed']) * 100),
                    ]) }}
                @endif
            </p>
        </div>
    </x-student.summary-section>

    <x-student.summary-section :title="__('Restrictions')" :count="$student->restrictions->count()">
        <ul class="space-y-2" data-test="summary-restrictions">
            @forelse ($student->restrictions as $restriction)
                <li wire:key="summary-restriction-{{ $restriction->id }}">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <x-kronofit.status :value="$restriction->severity" />
                        <span class="font-medium text-ink">{{ $restriction->target_name }}</span>
                    </div>
                    @if ($restriction->note)
                        <div class="mt-0.5 text-xs text-ink-subtle">{{ $restriction->note }}</div>
                    @endif
                </li>
            @empty
                <li class="text-xs text-ink-subtle">{{ __('No restrictions.') }}</li>
            @endforelse
        </ul>
    </x-student.summary-section>

    <x-student.summary-section :title="__('Profile')">
        <div class="space-y-2">
            <div class="text-xs text-ink-subtle">{{ $student->profileTemplate?->name ?? __('No profile applied.') }}</div>
            @if ($student->tags->isNotEmpty())
                <div class="flex flex-wrap gap-1">
                    @foreach ($student->tags as $tag)
                        <x-kronofit.badge wire:key="summary-tag-{{ $tag->id }}">{{ $tag->name }}</x-kronofit.badge>
                    @endforeach
                </div>
            @endif
        </div>
    </x-student.summary-section>

    <x-student.summary-section :title="__('History and notes')" :last="true">
        <div class="space-y-3">
            @can('update', $student)
                <form wire:submit="addNote" class="space-y-2">
                    <flux:textarea wire:model="note" rows="2" :placeholder="$student->consent_at ? __('A note for the next time, e.g., prefers machines, knee sore on Mondays') : __('A note for the next time, e.g., prefers machines, trains before work')" data-test="summary-note" />
                    @unless ($student->consent_at)
                        <p class="text-2xs text-ink-subtle">{{ __('No health consent on record yet: leave injuries and health conditions out of the notes for now.') }}</p>
                    @endunless
                    <flux:button type="submit" size="xs" icon="plus">{{ __('Add note') }}</flux:button>
                </form>
            @endcan

            <ul class="space-y-2.5" data-test="summary-notes">
                @forelse ($this->notes as $note)
                    <li wire:key="summary-note-{{ $note->id }}">
                        <div class="text-2xs text-ink-subtle">{{ $note->created_at->format('d/m/Y') }}@if ($note->author) · {{ $note->author->name }}@endif</div>
                        <div class="line-clamp-3 text-xs whitespace-pre-line text-ink">{{ $note->body }}</div>
                    </li>
                @empty
                    <li class="text-xs text-ink-subtle">{{ __('Nothing recorded yet.') }}</li>
                @endforelse
            </ul>

            <flux:link :href="route('students.show', $student).'#historico'" wire:navigate class="text-xs">{{ __('See the full history') }}</flux:link>
        </div>
    </x-student.summary-section>
</div>
