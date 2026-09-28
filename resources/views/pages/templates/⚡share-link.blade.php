<?php

use App\Actions\Sharing\ShareResource;
use App\Models\ProgramTemplate;
use App\Models\ShareLink;
use App\Models\Workout;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The "Share" button of a program template or of one of its workouts, and its
 * dialog: create the public link and copy it. The link opens for a day, showing
 * only the template's own content, read only, to anyone who has it.
 */
new class extends Component {
    #[Locked]
    public ?ProgramTemplate $template = null;

    #[Locked]
    public ?Workout $workout = null;

    public function mount(?ProgramTemplate $template = null, ?Workout $workout = null): void
    {
        abort_if(($template === null) === ($workout === null), 500, 'Share a template or a workout.');
        abort_if($workout !== null && $workout->program_template_id === null, 404);

        $this->template = $template;
        $this->workout = $workout;
    }

    public function resource(): ProgramTemplate|Workout
    {
        return $this->workout ?? $this->template;
    }

    /**
     * The template whose rights decide; a workout follows its template.
     */
    private function owner(): ProgramTemplate
    {
        return $this->template ?? $this->workout->template;
    }

    public function modalName(): string
    {
        return $this->workout ? 'share-workout-'.$this->workout->id : 'share-template';
    }

    /**
     * The latest link, open or expired: it tells which state the dialog is in.
     */
    #[Computed]
    public function link(): ?ShareLink
    {
        return $this->resource()->shareLinks()->latest('id')->first();
    }

    public function open(): void
    {
        Gate::authorize('share', $this->owner());

        unset($this->link);
        Flux::modal($this->modalName())->show();
    }

    public function share(ShareResource $share): void
    {
        Gate::authorize('share', $this->owner());

        $share->handle($this->resource(), Auth::user());

        unset($this->link);
        Flux::toast(variant: 'success', text: __('Link created. It opens for 24 hours, without logging in.'));
    }
}; ?>

@php
    $link = $this->link;
    $isWorkout = $workout !== null;
@endphp

<div>
    @can('share', $template ?? $workout->template)
        <flux:button size="sm" icon="link" wire:click="open" data-test="share-open">
            {{ __('Share') }}
            @if ($link?->isActive())
                <span class="size-1.5 rounded-full bg-lime-500" aria-hidden="true"></span>
                <span class="sr-only">{{ __('Link on') }}</span>
            @endif
        </flux:button>

        <x-kronofit.dialog
            :name="$this->modalName()"
            :title="$isWorkout ? __('Share workout') : __('Share schedule')"
            :description="$isWorkout
                ? __('A public, read-only page with this workout and its activation map.')
                : __('A public, read-only page with this schedule and its workouts.')"
        >
            <div class="space-y-4" data-test="share-dialog">
                @if ($link?->isActive())
                    <flux:input :value="$link->url()" :label="__('Public link')" readonly copyable data-test="share-url" />

                    <p class="flex items-center gap-1.5 text-sm text-ink-muted" data-test="share-expires">
                        <flux:icon.clock variant="micro" class="size-4 shrink-0 text-ink-subtle" />
                        {{ __('Opens until :date at :time (:left).', [
                            'date' => $link->expires_at->format('d/m'),
                            'time' => $link->expires_at->format('H:i'),
                            'left' => $link->expires_at->diffForHumans(['parts' => 1]),
                        ]) }}
                    </p>
                    <p class="text-sm text-ink-muted">{{ __('Anyone with the link sees it without logging in. Students and the team never show.') }}</p>

                    <x-kronofit.form-actions>
                        <flux:modal.close>
                            <flux:button variant="filled">{{ __('Close') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="primary" icon="arrow-top-right-on-square" :href="$link->url()" target="_blank" rel="noopener noreferrer">{{ __('Open') }}</flux:button>
                    </x-kronofit.form-actions>
                @else
                    @if ($link)
                        <x-kronofit.alert tone="neutral" data-test="share-expired">
                            {{ __('The last link expired on :date at :time and no longer opens.', ['date' => $link->expires_at->format('d/m'), 'time' => $link->expires_at->format('H:i')]) }}
                        </x-kronofit.alert>
                    @else
                        <p class="text-sm text-ink-muted" data-test="share-none">{{ __('No link yet. Create one to send it to anyone, even without an account.') }}</p>
                    @endif

                    <ul class="list-inside list-disc space-y-1 text-sm text-ink-muted">
                        <li>{{ __('Shows the workouts, exercises and prescription.') }}</li>
                        <li>{{ __('Never shows students, the team or history.') }}</li>
                        <li>{{ __('Opens for 24 hours, then stops working on its own.') }}</li>
                    </ul>

                    <x-kronofit.form-actions>
                        <flux:modal.close>
                            <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="primary" icon="link" wire:click="share" data-test="share-create">{{ $link ? __('Create new link') : __('Create link') }}</flux:button>
                    </x-kronofit.form-actions>
                @endif
            </div>
        </x-kronofit.dialog>
    @endcan
</div>
