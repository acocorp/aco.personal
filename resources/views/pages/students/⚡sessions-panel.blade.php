<?php

use App\Enums\SessionStatus;
use App\Models\Student;
use App\Models\WorkoutSession;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public const PAGE = 10;

    public Student $student;

    public int $limit = self::PAGE;

    public ?string $selectedUlid = null;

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

    #[Computed]
    public function selected(): ?WorkoutSession
    {
        return $this->selectedUlid
            ? $this->student->sessions()->with(['items', 'logger:id,name'])->where('ulid', $this->selectedUlid)->first()
            : null;
    }

    public function open(string $ulid): void
    {
        Gate::authorize('view', $this->student);

        $this->selectedUlid = $ulid;
        abort_if($this->selected === null, 404);

        Flux::modal('workout-session')->show();
    }

    public function showMore(): void
    {
        $this->limit += self::PAGE;
    }

    public function delete(): void
    {
        Gate::authorize('update', $this->student);

        $session = $this->selected;
        abort_if($session === null, 404);

        $session->delete();

        activity()
            ->performedOn($this->student)
            ->causedBy(Auth::user())
            ->event('session_removed')
            ->withProperties(['workout' => $session->workout_label, 'performed_on' => $session->performed_on->toDateString()])
            ->log('session_removed');

        $this->selectedUlid = null;
        unset($this->sessions, $this->recentCount, $this->selected);

        Flux::modal('workout-session')->close();
        Flux::toast(variant: 'success', text: __('Logged workout removed.'));
        $this->dispatch('student-history-changed');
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
                <x-kronofit.row dense :action="'open(\''.$session->ulid.'\')'" wire:key="workout-session-{{ $session->ulid }}" data-test="workout-session">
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

    <x-kronofit.drawer name="workout-session" size="sm">
        @if ($session = $this->selected)
            <x-slot:heading>
                <h2 class="text-base font-semibold text-ink">{{ $session->workout_label }}</h2>
                <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-sm text-ink-muted">
                    <x-kronofit.status-icon :status="$session->status" />
                    {{ $session->status->label() }} ·
                    <span class="first-letter:uppercase">{{ $session->performed_on->translatedFormat('l, d/m/Y') }}</span>
                </p>
            </x-slot:heading>

            <div class="space-y-6">
                @if ($session->items->isNotEmpty())
                    <x-kronofit.rows data-test="workout-session-items">
                        @foreach ($session->items as $item)
                            <x-kronofit.row dense wire:key="item-log-{{ $item->id }}">
                                <x-slot:leading><x-exercise.thumb :exercise="app(App\Services\ExerciseCatalog::class)->find($item->exercise_key)" size="sm" /></x-slot:leading>
                                <span @class(['text-ink-subtle line-through' => ! $item->done])>{{ $item->exercise_name }}</span>
                                <x-slot:trailing>
                                    <span class="text-xs tabular-nums text-ink-muted">{{ $item->done ? ($item->summary() ?: '—') : __('Not done') }}</span>
                                </x-slot:trailing>
                            </x-kronofit.row>
                        @endforeach
                    </x-kronofit.rows>
                @endif

                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="eyebrow">{{ __('Effort') }}</dt>
                        <dd class="mt-1 text-ink">{{ $session->difficulty ? $session->difficulty->value.' · '.$session->difficulty->label() : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">{{ __('Logged by') }}</dt>
                        <dd class="mt-1 text-ink">{{ $session->logger?->name ?? '—' }}</dd>
                    </div>
                </dl>

                @if ($session->feedback)
                    <div>
                        <div class="eyebrow">{{ __('How it went') }}</div>
                        <p class="mt-1 text-sm whitespace-pre-line text-ink" data-test="workout-session-feedback">{{ $session->feedback }}</p>
                    </div>
                @endif
            </div>

            @can('update', $student)
                <x-slot:footer>
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete" wire:kf-confirm="{{ __('Remove this logged workout?') }}" data-confirm-label="{{ __('Remove') }}" data-test="workout-session-delete">{{ __('Remove') }}</flux:button>
                </x-slot:footer>
            @endcan
        @endif
    </x-kronofit.drawer>
</x-kronofit.section>
