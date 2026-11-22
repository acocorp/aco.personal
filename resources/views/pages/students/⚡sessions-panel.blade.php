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

{{-- Logging a workout is the page header's primary action, right above: no second button here. --}}
<x-aco.section :title="__('Logged workouts')" :description="$this->sessions->isNotEmpty() ? trans_choice(':count workout in the last 30 days.|:count workouts in the last 30 days.', $this->recentCount) : null">
    @if ($this->sessions->isEmpty())
        <x-aco.empty-state icon="clipboard-document-check" :title="__('No workouts logged yet.')" :description="__('Log each session with the load lifted, and the history builds up here.')" />
    @else
        <x-aco.rows data-test="student-workout-sessions">
            @foreach ($this->sessions->take($limit) as $session)
                <x-aco.row :action="'$dispatch(\'open-workout-session\', { ulid: \''.$session->ulid.'\' })'" wire:key="workout-session-{{ $session->ulid }}" data-test="workout-session">
                    <x-slot:leading><x-aco.date-tile :date="$session->performed_on" /></x-slot:leading>
                    {{ $session->workout_label }}
                    <x-slot:meta>
                        <x-aco.meta :items="[
                            $session->status->label(),
                            $session->items_count ? __(':done of :total exercises', ['done' => $session->done_count, 'total' => $session->items_count]) : null,
                            $session->difficulty ? __('Effort :value/5', ['value' => $session->difficulty->value]) : null,
                        ]" />
                    </x-slot:meta>
                    <x-slot:trailing>
                        <x-aco.status-icon :status="$session->status" />
                        <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" />
                    </x-slot:trailing>
                </x-aco.row>
            @endforeach
        </x-aco.rows>
    @endif

    @if ($this->sessions->count() > $limit)
        <flux:button size="sm" variant="ghost" wire:click="showMore" data-test="workout-sessions-more">{{ __('Show more') }}</flux:button>
    @endif
</x-aco.section>
