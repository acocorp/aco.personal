<?php

use App\Enums\SessionStatus;
use App\Models\Student;
use App\Models\WorkoutSession;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The logged workouts of the history tab. Each row opens students.session-drawer.
 */
new class extends Component {
    public const PAGE = 10;

    public Student $student;

    public int $limit = self::PAGE;

    public function mount(Student $student): void
    {
        $this->student = $student;
    }

    /**
     * One more than shown, to know whether there is a next page.
     *
     * @return Collection<int, WorkoutSession>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return $this->student->sessions()
            ->withCount(['items', 'items as done_count' => fn ($query) => $query->where('done', true)])
            ->limit($this->limit + 1)
            ->get();
    }

    /**
     * Workouts done or partly done in the last 30 days, today included.
     */
    #[Computed]
    public function recentCount(): int
    {
        return $this->student->sessions()
            ->where('performed_on', '>=', now()->subDays(29)->toDateString())
            ->where('status', '!=', SessionStatus::Skipped)
            ->count();
    }

    public function showMore(): void
    {
        $this->limit += self::PAGE;
    }

    #[On('student-history-changed')]
    public function refreshSessions(): void
    {
        unset($this->sessions, $this->recentCount);
    }
}; ?>

<x-kronofit.section :title="__('Logged workouts')">
    <x-slot:actions>
        <span class="text-xs text-ink-subtle" data-test="workout-sessions-recent">{{ trans_choice(':count workout in the last 30 days.|:count workouts in the last 30 days.', $this->recentCount) }}</span>
        @can('update', $student)
            <flux:button size="sm" icon="plus" :href="route('sessions.create', $student)" wire:navigate data-test="session-new">{{ __('Log workout') }}</flux:button>
        @endcan
    </x-slot:actions>

    @if ($this->sessions->isEmpty())
        <x-kronofit.empty-state icon="clipboard-document-check" :title="__('No workouts logged yet.')" :description="__('Log each session with the load lifted, and the history builds up here.')" />
    @else
        <x-kronofit.rows data-test="student-workout-sessions">
            @foreach ($this->sessions->take($limit) as $session)
                <x-kronofit.row dense :action="'$dispatch(\'open-workout-session\', { ulid: \''.$session->ulid.'\' })'" wire:key="workout-session-{{ $session->ulid }}" data-test="workout-session">
                    <x-slot:leading><x-kronofit.status-icon :status="$session->status" /></x-slot:leading>
                    {{ $session->workout_label }}
                    <span class="sr-only">{{ $session->status->label() }}</span>
                    <x-slot:meta>
                        <span class="first-letter:uppercase">{{ $session->performed_on->translatedFormat('D d/m') }}</span>
                        @if ($session->items_count)
                            · {{ __(':done of :total exercises', ['done' => $session->done_count, 'total' => $session->items_count]) }}
                        @endif
                        @if ($session->difficulty)
                            · {{ __('Effort :value/5', ['value' => $session->difficulty->value]) }}
                        @endif
                    </x-slot:meta>
                    <x-slot:trailing>
                        <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" />
                    </x-slot:trailing>
                </x-kronofit.row>
            @endforeach
        </x-kronofit.rows>
    @endif

    @if ($this->sessions->count() > $limit)
        <flux:button size="sm" variant="ghost" wire:click="showMore" data-test="workout-sessions-more">{{ __('Show more') }}</flux:button>
    @endif
</x-kronofit.section>
