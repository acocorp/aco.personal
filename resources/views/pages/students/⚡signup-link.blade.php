<?php

use App\Actions\Students\CreateSignupLink;
use App\Models\Membership;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public const MODAL = 'signup-link';

    #[Computed]
    public function membership(): ?Membership
    {
        $user = Auth::user();

        return $user->teamMemberships()->where('team_id', $user->current_team_id)->first();
    }

    #[On('open-signup-link')]
    public function open(CreateSignupLink $createSignupLink): void
    {
        Gate::authorize('create', Student::class);
        abort_if($this->membership === null, 403);

        $createSignupLink->handle($this->membership);

        Flux::modal(self::MODAL)->show();
    }

    public function renew(CreateSignupLink $createSignupLink): void
    {
        Gate::authorize('create', Student::class);
        abort_if($this->membership === null, 403);

        $createSignupLink->handle($this->membership, replace: true);

        Flux::toast(variant: 'success', text: __('New link created. The old one no longer opens.'));
    }
}; ?>

@php
    $url = $this->membership?->signupUrl();
@endphp

<div>
    @can('create', App\Models\Student::class)
        <flux:button size="sm" icon="link" wire:click="open" data-test="signup-link-open">{{ __('Sign-up link') }}</flux:button>

        <x-aco.dialog :name="self::MODAL" :title="__('Your sign-up link')" :description="__('Pin it on your social media or send it to whoever wants to train with you.')">
            <div class="space-y-4" data-test="signup-link-dialog">
                @if ($url)
                    <flux:input :value="$url" :label="__('Sign-up link')" readonly copyable data-test="signup-link-url" />
                @endif

                <ul class="list-inside list-disc space-y-1 text-sm text-ink-muted">
                    <li>{{ __('The student fills in name, WhatsApp, goals and health, and authorizes recording health information.') }}</li>
                    <li>{{ __('They join your students right away, as active.') }}</li>
                    <li>{{ __('The link does not expire and works for as many students as you want.') }}</li>
                </ul>

                <x-aco.form-actions>
                    <flux:button
                        variant="ghost"
                        icon="arrow-path"
                        wire:click="renew"
                        wire:aco-confirm="{{ __('Create a new sign-up link?') }}"
                        data-confirm-body="{{ __('The current link stops working, wherever it was shared. Update it on your social media.') }}"
                        data-confirm-label="{{ __('Create new link') }}"
                        class="me-auto"
                        data-test="signup-link-renew"
                    >{{ __('New link') }}</flux:button>
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Close') }}</flux:button>
                    </flux:modal.close>
                    @if ($url)
                        <flux:button variant="primary" icon="arrow-top-right-on-square" :href="$url" target="_blank" rel="noopener noreferrer">{{ __('Open') }}</flux:button>
                    @endif
                </x-aco.form-actions>
            </div>
        </x-aco.dialog>
    @endcan
</div>
