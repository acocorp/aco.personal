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

<flux:card class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading>{{ __('Logged workouts') }}</flux:heading>
            <flux:text data-test="workout-sessions-recent">{{ trans_choice(':count workout in the last 30 days.|:count workouts in the last 30 days.', $this->recentCount) }}</flux:text>
        </div>
        @can('update', $student)
            <flux:button size="sm" icon="plus" :href="route('sessions.create', $student)" wire:navigate data-test="session-new">{{ __('Log workout') }}</flux:button>
        @endcan
    </div>

    <div class="-mx-2 space-y-1" data-test="student-workout-sessions">
        @forelse ($this->sessions->take($limit) as $session)
            <button
                type="button"
                wire:key="workout-session-{{ $session->ulid }}"
                wire:click="open('{{ $session->ulid }}')"
                class="flex w-full items-center gap-3 rounded-lg p-2 text-left transition hover:bg-zinc-100 dark:hover:bg-zinc-800"
                data-test="workout-session"
            >
                <x-lab.status-badge :status="$session->status" />
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium">{{ $session->workout_label }}</span>
                    <span class="block truncate text-xs text-zinc-500">
                        <span class="capitalize">{{ $session->performed_on->translatedFormat('D d/m') }}</span>
                        @if ($session->items_count)
                            · {{ __(':done of :total exercises', ['done' => $session->done_count, 'total' => $session->items_count]) }}
                        @endif
                        @if ($session->difficulty)
                            · {{ __('Effort :value/5', ['value' => $session->difficulty->value]) }}
                        @endif
                    </span>
                </span>
                <span class="sr-only">{{ $session->status->label() }}</span>
                <flux:icon.chevron-right variant="micro" class="text-zinc-400" />
            </button>
        @empty
            <flux:text class="px-2">{{ __('No workouts logged yet.') }}</flux:text>
        @endforelse
    </div>

    @if ($this->sessions->count() > $limit)
        <flux:button size="sm" variant="ghost" wire:click="showMore" data-test="workout-sessions-more">{{ __('Show more') }}</flux:button>
    @endif

    <flux:modal name="workout-session" focusable class="w-full max-w-lg">
        @if ($session = $this->selected)
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ $session->workout_label }}</flux:heading>
                    <flux:subheading class="flex flex-wrap items-center gap-1.5">
                        <x-lab.status-badge :status="$session->status" />
                        {{ $session->status->label() }} ·
                        <span class="capitalize">{{ $session->performed_on->translatedFormat('l, d/m/Y') }}</span>
                    </flux:subheading>
                </div>

                @if ($session->items->isNotEmpty())
                    <ul class="divide-y divide-zinc-200 dark:divide-zinc-700" data-test="workout-session-items">
                        @foreach ($session->items as $item)
                            <li wire:key="item-log-{{ $item->id }}" class="flex items-center gap-3 py-2 text-sm">
                                <x-exercise.thumb :exercise="app(App\Services\ExerciseCatalog::class)->find($item->exercise_key)" size="sm" />
                                <span @class(['min-w-0 flex-1', 'text-zinc-400 line-through' => ! $item->done])>{{ $item->exercise_name }}</span>
                                <span class="shrink-0 tabular-nums text-zinc-500">{{ $item->done ? ($item->summary() ?: '—') : __('Not done') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-zinc-500">{{ __('Effort') }}</dt>
                        <dd>{{ $session->difficulty ? $session->difficulty->value.' · '.$session->difficulty->label() : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('Logged by') }}</dt>
                        <dd>{{ $session->logger?->name ?? '—' }}</dd>
                    </div>
                </dl>

                @if ($session->feedback)
                    <div class="space-y-1">
                        <flux:heading>{{ __('How it went') }}</flux:heading>
                        <flux:text class="whitespace-pre-line" data-test="workout-session-feedback">{{ $session->feedback }}</flux:text>
                    </div>
                @endif

                @can('update', $student)
                    <div class="flex justify-end">
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Remove this logged workout?') }}" data-test="workout-session-delete">{{ __('Remove') }}</flux:button>
                    </div>
                @endcan
            </div>
        @endif
    </flux:modal>
</flux:card>
