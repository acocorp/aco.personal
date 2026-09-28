<?php

use App\Models\Student;
use App\Models\WorkoutSession;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The drawer of one logged workout: exercises, loads, effort and how it went.
 * Rendered once per profile, outside the tabs, so the follow-up and the history
 * both open it with the open-workout-session event.
 */
new class extends Component {
    #[Locked]
    public Student $student;

    public ?string $selectedUlid = null;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student;
    }

    #[Computed]
    public function selected(): ?WorkoutSession
    {
        return $this->selectedUlid
            ? $this->student->sessions()->with(['items', 'logger:id,name', 'appointment:id,starts_at'])->where('ulid', $this->selectedUlid)->first()
            : null;
    }

    #[On('open-workout-session')]
    public function open(string $ulid): void
    {
        Gate::authorize('view', $this->student);

        $this->selectedUlid = $ulid;
        unset($this->selected);
        abort_if($this->selected === null, 404);

        Flux::modal('workout-session')->show();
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
        unset($this->selected);

        Flux::modal('workout-session')->close();
        Flux::toast(variant: 'success', text: __('Logged workout removed.'));
        $this->dispatch('student-history-changed');
    }
}; ?>

<div>
    <x-kronofit.drawer name="workout-session" size="sm">
        @if ($session = $this->selected)
            <x-slot:heading>
                <h2 class="text-base font-semibold text-ink">{{ $session->workout_label }}</h2>
                <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-sm text-ink-muted">
                    <x-kronofit.status-icon :status="$session->status" />
                    {{ $session->status->label() }} ·
                    <span class="first-letter:uppercase">{{ $session->performed_on->translatedFormat('l, d/m/Y') }}</span>
                    @if ($session->appointment)
                        · {{ __('session at :time', ['time' => $session->appointment->starts_at->format('H:i')]) }}
                    @endif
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
</div>
