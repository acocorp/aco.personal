<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionStatus;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentNote;
use App\Models\WorkoutSession;
use Carbon\CarbonInterface;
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
     * Workouts done per week (skipped ones left out), oldest first, and the
     * share of sessions attended in the last 30 days.
     *
     * @return array{weeks: list<array{start: CarbonInterface, count: int}>, last30: int, attended: int, missed: int}
     */
    #[Computed]
    public function frequency(): array
    {
        $firstWeek = now()->startOfWeek(CarbonInterface::MONDAY)->subWeeks(self::WEEKS - 1);

        $done = $this->student->sessions()
            ->reorder()
            ->where('status', '!=', SessionStatus::Skipped)
            ->where('performed_on', '>=', $firstWeek->toDateString())
            ->pluck('performed_on');

        $weeks = collect(range(0, self::WEEKS - 1))->map(function (int $offset) use ($firstWeek, $done) {
            $start = $firstWeek->copy()->addWeeks($offset);

            return [
                'start' => $start,
                'count' => $done->filter(fn (CarbonInterface $day) => $day->betweenIncluded($start, $start->copy()->endOfWeek(CarbonInterface::SUNDAY)))->count(),
            ];
        })->all();

        $attendance = $this->student->appointments()
            ->reorder()
            ->whereBetween('starts_at', [now()->subDays(30), now()])
            ->whereIn('status', [AppointmentStatus::Done, AppointmentStatus::Missed])
            ->pluck('status');

        return [
            'weeks' => $weeks,
            'last30' => $done->filter(fn (CarbonInterface $day) => $day->gte(now()->subDays(29)->startOfDay()))->count(),
            'attended' => $attendance->filter(fn (AppointmentStatus $status) => $status === AppointmentStatus::Done)->count(),
            'missed' => $attendance->filter(fn (AppointmentStatus $status) => $status === AppointmentStatus::Missed)->count(),
        ];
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

    /**
     * WhatsApp link for the phone; Brazilian numbers without a country code get 55.
     */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->student->phone);

        if ($digits === null || strlen($digits) < 10) {
            return null;
        }

        return 'https://wa.me/'.(strlen($digits) <= 11 ? '55' : '').$digits;
    }
}; ?>

@php($frequency = $this->frequency)

<div class="space-y-1 text-sm" data-test="student-summary">
    <div class="flex items-center gap-3 pb-3">
        <flux:avatar :name="$student->name" />
        <div class="min-w-0">
            <a href="{{ route('students.show', $student) }}" wire:navigate class="block truncate font-medium hover:underline">{{ $student->name }}</a>
            <div class="truncate text-xs text-zinc-500">
                {{ collect([
                    $student->status->label(),
                    $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null,
                ])->filter()->implode(' · ') }}
            </div>
        </div>
    </div>

    @if ($student->goal)
        <div class="pb-2 text-xs text-zinc-600 dark:text-zinc-300">
            <span class="font-medium">{{ __('Goal') }}:</span> {{ $student->goal }}
        </div>
    @endif

    <x-student.summary-section :title="__('Contacts')">
        @if ($student->phone)
            <div class="flex flex-wrap items-center gap-2">
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $student->phone) }}" class="tabular-nums hover:underline">{{ $student->phone }}</a>
                @if ($whatsapp = $this->whatsappUrl())
                    <flux:button size="xs" variant="ghost" icon="chat-bubble-left-right" :href="$whatsapp" target="_blank" rel="noopener">WhatsApp</flux:button>
                @endif
            </div>
        @else
            <flux:text class="text-xs">{{ __('No contact yet.') }}</flux:text>
        @endif
    </x-student.summary-section>

    <x-student.summary-section :title="__('Phase history')" :count="$this->programs->count()">
        <ul class="space-y-1" data-test="summary-phases">
            @forelse ($this->programs as $program)
                @php($status = $program->status())
                <li wire:key="summary-phase-{{ $program->ulid }}">
                    <a
                        href="{{ route('programs.show', ['student' => $student, 'program' => $program]) }}"
                        wire:navigate
                        @class([
                            '-mx-2 flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 transition',
                            'bg-zinc-100 dark:bg-white/10' => $program->id === $programId,
                            'hover:bg-zinc-50 dark:hover:bg-white/5' => $program->id !== $programId,
                        ])
                        @if ($program->id === $programId) aria-current="page" @endif
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-medium">{{ $program->name }}</span>
                            <span class="block text-xs tabular-nums text-zinc-500">{{ $program->starts_on->format('d/m/y') }} – {{ $program->ends_on->format('d/m/y') }} · {{ trans_choice(':count workout|:count workouts', $program->workouts_count) }}</span>
                        </span>
                        <flux:badge size="sm" :color="$status->color()">{{ $status->label() }}</flux:badge>
                    </a>
                </li>
            @empty
                <flux:text class="text-xs">{{ __('No programs yet.') }}</flux:text>
            @endforelse
        </ul>
    </x-student.summary-section>

    <x-student.summary-section :title="__('Workout history')">
        <ul class="space-y-1.5" data-test="summary-sessions">
            @forelse ($this->sessions as $session)
                <li wire:key="summary-session-{{ $session->ulid }}" class="flex items-center gap-2">
                    <x-lab.status-badge :status="$session->status" />
                    <span class="min-w-0 flex-1 truncate">{{ $session->workout_label }}</span>
                    <span class="shrink-0 text-xs tabular-nums text-zinc-500">
                        {{ $session->performed_on->format('d/m') }}@if ($session->difficulty) · {{ $session->difficulty->value }}/5 @endif
                    </span>
                    <span class="sr-only">{{ $session->status->label() }}</span>
                </li>
            @empty
                <flux:text class="text-xs">{{ __('No workouts logged yet.') }}</flux:text>
            @endforelse
        </ul>
    </x-student.summary-section>

    <x-student.summary-section :title="__('Frequency')">
        @php($peak = max(1, collect($frequency['weeks'])->max('count')))
        <div class="space-y-3" data-test="summary-frequency">
            <div class="flex h-14 items-end gap-1" role="img" aria-label="{{ trans_choice(':count workout in the last 30 days.|:count workouts in the last 30 days.', $frequency['last30']) }}">
                @foreach ($frequency['weeks'] as $week)
                    <div class="flex h-full flex-1 flex-col justify-end" title="{{ __('Week of :date', ['date' => $week['start']->format('d/m')]) }}: {{ $week['count'] }}">
                        <div
                            @class(['w-full rounded-sm', 'bg-zinc-900 dark:bg-zinc-100' => $week['count'] > 0, 'bg-zinc-200 dark:bg-zinc-700' => $week['count'] === 0])
                            style="height: {{ $week['count'] > 0 ? max(12, $week['count'] / $peak * 100) : 6 }}%"
                        ></div>
                    </div>
                @endforeach
            </div>
            <div class="flex justify-between text-[10px] text-zinc-400">
                <span>{{ trans_choice(':count week ago|:count weeks ago', $this::WEEKS - 1) }}</span>
                <span>{{ __('This week') }}</span>
            </div>
            <div class="text-xs text-zinc-600 dark:text-zinc-300">
                {{ trans_choice(':count workout in the last 30 days.|:count workouts in the last 30 days.', $frequency['last30']) }}
                @if ($frequency['attended'] + $frequency['missed'] > 0)
                    <br>{{ __('Attendance: :attended of :total sessions (:rate%).', [
                        'attended' => $frequency['attended'],
                        'total' => $frequency['attended'] + $frequency['missed'],
                        'rate' => (int) round($frequency['attended'] / ($frequency['attended'] + $frequency['missed']) * 100),
                    ]) }}
                @endif
            </div>
        </div>
    </x-student.summary-section>

    <x-student.summary-section :title="__('Restrictions')" :count="$student->restrictions->count()">
        <ul class="space-y-2" data-test="summary-restrictions">
            @forelse ($student->restrictions as $restriction)
                <li wire:key="summary-restriction-{{ $restriction->id }}">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <flux:badge size="sm" :color="$restriction->severity->color()">{{ $restriction->severity->label() }}</flux:badge>
                        <span class="font-medium">{{ $restriction->target_name }}</span>
                    </div>
                    @if ($restriction->note)
                        <div class="mt-0.5 text-xs text-zinc-500">{{ $restriction->note }}</div>
                    @endif
                </li>
            @empty
                <flux:text class="text-xs">{{ __('No restrictions.') }}</flux:text>
            @endforelse
        </ul>
    </x-student.summary-section>

    <x-student.summary-section :title="__('Profile')">
        <div class="space-y-2">
            <div class="text-xs text-zinc-500">{{ $student->profileTemplate?->name ?? __('No profile applied.') }}</div>
            @if ($student->tags->isNotEmpty())
                <div class="flex flex-wrap gap-1">
                    @foreach ($student->tags as $tag)
                        <flux:badge size="sm" wire:key="summary-tag-{{ $tag->id }}">{{ $tag->name }}</flux:badge>
                    @endforeach
                </div>
            @endif
        </div>
    </x-student.summary-section>

    <x-student.summary-section :title="__('History and notes')" :last="true">
        <div class="space-y-3">
            @can('update', $student)
                <form wire:submit="addNote" class="space-y-2">
                    <flux:textarea wire:model="note" rows="2" :placeholder="__('A note for the next time, e.g., prefers machines, knee sore on Mondays')" data-test="summary-note" />
                    <flux:button type="submit" size="xs" icon="plus">{{ __('Add note') }}</flux:button>
                </form>
            @endcan

            <ul class="space-y-2.5" data-test="summary-notes">
                @forelse ($this->notes as $note)
                    <li wire:key="summary-note-{{ $note->id }}">
                        <div class="text-[11px] text-zinc-500">{{ $note->created_at->format('d/m/Y') }}@if ($note->author) · {{ $note->author->name }}@endif</div>
                        <div class="line-clamp-3 whitespace-pre-line text-xs">{{ $note->body }}</div>
                    </li>
                @empty
                    <flux:text class="text-xs">{{ __('Nothing recorded yet.') }}</flux:text>
                @endforelse
            </ul>

            <flux:link :href="route('students.show', $student)" wire:navigate class="text-xs">{{ __('See the full history') }}</flux:link>
        </div>
    </x-student.summary-section>
</div>
