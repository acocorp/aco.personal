<?php

use App\Actions\Students\CreateSignupLink;
use App\Models\ShareLink;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * On the profile of an Invited student: the sign-up link to send, how long it still
 * opens, a new one once it expired, and cancelling the invite (the student is
 * removed, the link stops working).
 */
new class extends Component {
    #[Locked]
    public Student $student;

    public function mount(Student $student): void
    {
        Gate::authorize('update', $student);

        $this->student = $student;
    }

    /**
     * The latest link, open or expired: it tells which state the panel is in.
     */
    #[Computed]
    public function link(): ?ShareLink
    {
        return $this->student->shareLinks()->latest('id')->first();
    }

    public function renew(CreateSignupLink $createSignupLink): void
    {
        Gate::authorize('update', $this->student);

        $createSignupLink->handle($this->student, Auth::user());

        unset($this->link);
        Flux::toast(variant: 'success', text: __('New link created. The old one no longer opens.'));
    }

    public function cancel(): void
    {
        Gate::authorize('delete', $this->student);

        DB::transaction(function () {
            $this->student->shareLinks()->active()->update(['expires_at' => now()]);
            $this->student->delete();
        });

        Flux::toast(variant: 'success', text: __('Invite cancelled.'));

        $this->redirectRoute('students.index', navigate: true);
    }
}; ?>

@php
    $link = $this->link;
    $firstName = Illuminate\Support\Str::before($student->name, ' ') ?: $student->name;
@endphp

<x-aco.alert tone="warning" :title="__('Waiting for :name to complete the sign-up', ['name' => $firstName])" icon="link" class="mb-6" data-test="signup-link-panel">
    <div class="mt-1 space-y-3">
        <p class="text-ink-muted">{{ __('Send this link to the student. They fill in their details, tell about injuries and pain, and authorize recording their health information.') }}</p>

        @if ($link?->isActive())
            <flux:input :value="$link->url()" :aria-label="__('Sign-up link')" readonly copyable data-test="signup-link-url" />
            <p class="flex items-center gap-1.5 text-ink-muted" data-test="signup-link-expires">
                <flux:icon.clock variant="micro" class="size-4 shrink-0 text-ink-subtle" />
                {{ __('Opens until :date at :time (:left), once.', [
                    'date' => $link->expires_at->format('d/m'),
                    'time' => $link->expires_at->format('H:i'),
                    'left' => $link->expires_at->diffForHumans(['parts' => 1]),
                ]) }}
            </p>
        @else
            <p class="text-ink-muted" data-test="signup-link-expired">
                {{ $link
                    ? __('The link expired on :date at :time and no longer opens.', ['date' => $link->expires_at->format('d/m'), 'time' => $link->expires_at->format('H:i')])
                    : __('No link yet.') }}
            </p>
        @endif

        <div class="flex flex-wrap gap-2">
            @unless ($link?->isActive())
                <flux:button size="sm" variant="primary" icon="link" wire:click="renew" data-test="signup-link-renew">{{ __('Create new link') }}</flux:button>
            @endunless
            <flux:button
                size="sm"
                variant="ghost"
                wire:click="cancel"
                wire:aco-confirm="{{ __('Cancel the invite of :name?', ['name' => $student->name]) }}"
                data-confirm-body="{{ __('The student leaves your list and the link stops working.') }}"
                data-confirm-label="{{ __('Cancel invite') }}"
                data-test="signup-link-cancel"
            >{{ __('Cancel invite') }}</flux:button>
        </div>
    </div>
</x-aco.alert>
