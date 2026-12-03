<?php

use App\Actions\Students\AccessLink;
use App\Actions\Students\RevokeAccess;
use App\Enums\StudentStatus;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public Student $student;

    #[Locked]
    public ?string $link = null;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student;
    }

    public function createLink(AccessLink $createLink): void
    {
        Gate::authorize('update', $this->student);
        abort_unless($this->student->status === StudentStatus::Active, 403);

        $this->link = $createLink->handle($this->student);
    }

    public function revoke(RevokeAccess $revoke): void
    {
        Gate::authorize('update', $this->student);

        $revoke->handle($this->student);
        $this->student->refresh();
        $this->link = null;

        Flux::toast(variant: 'success', text: __('Access ended. The student no longer signs in.'));
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $student);
    $active = $student->status === StudentStatus::Active;
    $firstName = Str::before($student->name, ' ') ?: $student->name;
    $area = preg_replace('#^https?://#', '', route('student.home'));
@endphp

<x-aco.section :title="__('Student access')" :description="__('Their phase, workouts and agenda, at :url.', ['url' => $area])" data-test="student-access">
    @if ($canEdit && $active)
        <x-slot:actions>
            <flux:button size="sm" icon="link" wire:click="createLink" data-test="student-access-link">
                {{ $student->hasAccess() ? __('Link for a new password') : __('Link to create a password') }}
            </flux:button>
        </x-slot:actions>
    @endif

    <div class="space-y-3 rounded-lg border border-line bg-surface p-4 text-sm">
        @if (! $active)
            <p class="text-ink-muted" data-test="student-access-inactive">{{ __('Inactive students do not sign in.') }}</p>
        @elseif ($student->hasAccess())
            <p class="flex items-start gap-2 text-ink" data-test="student-access-on">
                <flux:icon.check-circle variant="micro" class="mt-0.5 size-4 shrink-0 text-success" />
                <span>{{ __('Signs in with the WhatsApp :phone and the password they created.', ['phone' => $student->phone]) }}</span>
            </p>
            <p class="text-ink-subtle">
                {{ $student->last_login_at ? __('Last access :when.', ['when' => $student->last_login_at->diffForHumans()]) : __('Has not signed in yet.') }}
            </p>
        @else
            <p class="text-ink-muted" data-test="student-access-off">{{ __('No password yet. Send the link so :name creates one.', ['name' => $firstName]) }}</p>
        @endif

        @if ($link)
            <div class="space-y-2 border-t border-line pt-3" data-test="student-access-new-link">
                <flux:input :value="$link" :aria-label="__('Access link')" readonly copyable data-test="student-access-url" />
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="flex items-center gap-1.5 text-xs text-ink-subtle">
                        <flux:icon.clock variant="micro" class="size-3.5 shrink-0" />
                        {{ __('Opens once, for 7 days. A new link cancels this one.') }}
                    </p>
                    @if ($whatsapp = $student->whatsappUrl())
                        <flux:button
                            size="xs"
                            variant="ghost"
                            icon="chat-bubble-left-ellipsis"
                            :href="$whatsapp.'?text='.rawurlencode(__('Hi, :name! To see your workouts and agenda, create your password on this link: :url', ['name' => $firstName, 'url' => $link]))"
                            target="_blank"
                            rel="noopener"
                            data-test="student-access-whatsapp"
                        >{{ __('Send on WhatsApp') }}</flux:button>
                    @endif
                </div>
            </div>
        @endif

        @if ($canEdit && $student->hasAccess())
            <div class="border-t border-line pt-3">
                <flux:button
                    size="xs"
                    variant="ghost"
                    wire:click="revoke"
                    wire:aco-confirm="{{ __('End the access of :name?', ['name' => $student->name]) }}"
                    data-confirm-body="{{ __('Their password stops working on every device. A new access link brings it back.') }}"
                    data-confirm-label="{{ __('End access') }}"
                    data-test="student-access-revoke"
                >{{ __('End access') }}</flux:button>
            </div>
        @endif
    </div>
</x-aco.section>
