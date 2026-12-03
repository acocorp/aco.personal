<?php

use App\Concerns\PasswordValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

new #[Title('Security settings')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    #[Locked]
    public bool $hasPassword;

    #[Locked]
    public bool $googleConnected;

    #[Locked]
    public bool $canUseGoogle;

    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;

    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->hasPassword = auth()->user()->hasPassword();
        $this->googleConnected = auth()->user()->google_id !== null;
        $this->canUseGoogle = filled(config('services.google.client_id'));
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
    }

    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                ...$this->hasPassword ? ['current_password' => $this->currentPasswordRules()] : [],
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: $this->hasPassword ? __('Password updated.') : __('Password created.'));

        $this->hasPassword = true;
    }

    public function disconnectGoogle(): void
    {
        if (! $this->hasPassword) {
            $this->addError('google', __('Create a password before disconnecting Google, or you will have no way to sign in.'));

            return;
        }

        Auth::user()->forceFill(['google_id' => null])->save();
        $this->googleConnected = false;

        Flux::toast(variant: 'success', text: __('Google disconnected.'));
    }

    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
    }
}; ?>

@php
    $removePasskeyQuestion = __('Are you sure you want to remove the passkey ":name"? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName]);
@endphp

<x-pages::settings.layout :heading="__('Security')" :subheading="__('Password, two-factor authentication and passkeys.')">
    @if ($canManageTwoFactor && ! $twoFactorEnabled)
        <x-aco.alert tone="warning" :title="__('Two-factor authentication is required')" data-test="two-factor-required">
            {{ __('Enable it to use :app. Your account holds your students\' health data, so a password alone is not enough.', ['app' => config('app.name', 'aço.personal')]) }}

            <x-slot:actions>
                <flux:modal.trigger name="two-factor-setup-modal">
                    <flux:button variant="primary" size="sm" icon="shield-check" wire:click="$dispatch('start-two-factor-setup')">{{ __('Enable 2FA') }}</flux:button>
                </flux:modal.trigger>
            </x-slot:actions>
        </x-aco.alert>
    @endif

    <x-aco.panel
        :title="$hasPassword ? __('Update password') : __('Create a password')"
        :description="$hasPassword ? __('Ensure your account is using a long, random password to stay secure') : __('You sign in with Google. A password lets you sign in without it too.')"
    >
        <form method="POST" wire:submit="updatePassword" id="password-form" class="space-y-5">
            @if ($hasPassword)
                <flux:input wire:model="current_password" :label="__('Current password')" type="password" required autocomplete="current-password" viewable />
            @endif
            <flux:input
                wire:model="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
        </form>

        <x-slot:footer>
            <x-aco.loading target="updatePassword">{{ __('Saving…') }}</x-aco.loading>
            <flux:button variant="primary" size="sm" type="submit" form="password-form" class="ms-auto" data-test="update-password-button">{{ __('Save') }}</flux:button>
        </x-slot:footer>
    </x-aco.panel>

    @if ($canManageTwoFactor)
        <x-aco.panel :title="__('Two-factor authentication')" :description="__('Manage your two-factor authentication settings')">
            <div class="space-y-4 text-sm" wire:cloak>
                @if ($twoFactorEnabled)
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <x-aco.badge tone="success" icon="shield-check" size="md">{{ __('Enabled') }}</x-aco.badge>
                        <flux:button variant="danger" size="sm" wire:click="disable" wire:aco-confirm="{{ __('Disable two-factor authentication?') }}" data-confirm-label="{{ __('Disable 2FA') }}">{{ __('Disable 2FA') }}</flux:button>
                    </div>
                    <p class="text-ink-muted">{{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}</p>

                    <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                @else
                    <p class="text-ink-muted">{{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}</p>

                    <flux:modal.trigger name="two-factor-setup-modal">
                        <flux:button variant="primary" size="sm" icon="shield-check" wire:click="$dispatch('start-two-factor-setup')">{{ __('Enable 2FA') }}</flux:button>
                    </flux:modal.trigger>

                    <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                @endif
            </div>
        </x-aco.panel>
    @endif

    @if ($canManagePasskeys)
        <x-aco.panel :title="__('Passkeys')" :description="__('Manage your passkeys for passwordless sign-in')" :padding="false">
            <div wire:cloak>
                @if ($passkeys === [])
                    <x-aco.empty-state plain icon="key" :title="__('No passkeys yet')" :description="__('Add a passkey to sign in without a password')" />
                @else
                    <x-aco.rows flush>
                        @foreach ($passkeys as $passkey)
                            <x-aco.row wire:key="passkey-{{ $passkey['id'] }}">
                                <x-slot:leading>
                                    <div class="grid size-8 place-items-center rounded-md bg-selected text-ink-subtle"><flux:icon.key variant="micro" class="size-4" /></div>
                                </x-slot:leading>
                                <span class="flex items-center gap-2">
                                    {{ $passkey['name'] }}
                                    @if ($passkey['authenticator'])
                                        <x-aco.badge>{{ $passkey['authenticator'] }}</x-aco.badge>
                                    @endif
                                </span>
                                <x-slot:meta>
                                    {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                    @if ($passkey['last_used_at_diff'])
                                        · {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                    @endif
                                </x-slot:meta>
                                <x-slot:trailing>
                                    <x-aco.icon-button icon="trash" :label="__('Remove passkey')" wire:click="confirmDelete({{ $passkey['id'] }})" />
                                </x-slot:trailing>
                            </x-aco.row>
                        @endforeach
                    </x-aco.rows>
                @endif

                <div class="border-t border-line p-4">
                    <x-passkey-registration />
                </div>
            </div>
        </x-aco.panel>
    @endif

    @if ($canUseGoogle || $googleConnected)
        <x-aco.panel :title="__('Google')" :description="__('Sign in with your Google account, without typing a password.')">
            <div class="space-y-3 text-sm" data-test="google-panel">
                @if ($googleConnected)
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <x-aco.badge tone="success" icon="check-circle" size="md">{{ __('Connected') }}</x-aco.badge>
                        <flux:button size="sm" wire:click="disconnectGoogle" wire:aco-confirm="{{ __('Disconnect Google? You will sign in with your email and password.') }}" data-confirm-label="{{ __('Disconnect') }}" :disabled="! $hasPassword" data-test="google-disconnect">{{ __('Disconnect') }}</flux:button>
                    </div>

                    @unless ($hasPassword)
                        <p class="text-ink-muted">{{ __('Create a password before disconnecting Google, or you will have no way to sign in.') }}</p>
                    @endunless

                    <flux:error name="google" />
                @else
                    <x-auth.google route="google.connect" :label="__('Connect Google')" size="sm" />
                @endif
            </div>
        </x-aco.panel>
    @endif

    <x-aco.dialog
        name="delete-passkey-modal"
        size="sm"
        :title="__('Remove passkey')"
        :description="$removePasskeyQuestion"
        @close="closeDeleteModal"
        wire:model="showDeleteModal"
    >
        <x-aco.form-actions>
            <flux:button variant="filled" wire:click="closeDeleteModal">{{ __('Cancel') }}</flux:button>
            <flux:button variant="danger" wire:click="deletePasskey">{{ __('Remove passkey') }}</flux:button>
        </x-aco.form-actions>
    </x-aco.dialog>
</x-pages::settings.layout>
