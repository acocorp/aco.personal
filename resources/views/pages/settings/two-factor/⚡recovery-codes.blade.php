<?php

use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public array $recoveryCodes = [];

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->loadRecoveryCodes();
    }

    /**
     * Generate new recovery codes for the user.
     */
    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generateNewRecoveryCodes): void
    {
        $generateNewRecoveryCodes(auth()->user());

        $this->loadRecoveryCodes();
    }

    /**
     * Load the recovery codes for the user.
     */
    private function loadRecoveryCodes(): void
    {
        $user = auth()->user();

        if ($user->hasEnabledTwoFactorAuthentication() && $user->two_factor_recovery_codes) {
            try {
                $this->recoveryCodes = json_decode(decrypt($user->two_factor_recovery_codes), true);
            } catch (Exception) {
                $this->addError('recoveryCodes', 'Failed to load recovery codes');

                $this->recoveryCodes = [];
            }
        }
    }
}; ?>

<div class="space-y-3 rounded-lg border border-line bg-surface-2 p-4" wire:cloak x-data="{ showRecoveryCodes: false }">
    <div class="space-y-1">
        <div class="flex items-center gap-2 font-medium text-ink">
            <flux:icon.lock-closed variant="micro" class="size-4 text-ink-subtle" />
            {{ __('2FA recovery codes') }}
        </div>
        <p class="text-ink-muted">{{ __('Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.') }}</p>
    </div>

    <div class="flex flex-wrap gap-2">
        <flux:button size="sm" x-show="!showRecoveryCodes" icon="eye" x-on:click="showRecoveryCodes = true" aria-expanded="false" aria-controls="recovery-codes-section">{{ __('View recovery codes') }}</flux:button>
        <flux:button size="sm" x-show="showRecoveryCodes" x-cloak icon="eye-slash" x-on:click="showRecoveryCodes = false" aria-expanded="true" aria-controls="recovery-codes-section">{{ __('Hide recovery codes') }}</flux:button>

        @if (filled($recoveryCodes))
            <flux:button size="sm" variant="ghost" x-show="showRecoveryCodes" x-cloak icon="arrow-path" wire:click="regenerateRecoveryCodes">{{ __('Regenerate codes') }}</flux:button>
        @endif
    </div>

    <div x-show="showRecoveryCodes" x-cloak x-transition id="recovery-codes-section" class="space-y-3" x-bind:aria-hidden="!showRecoveryCodes">
        @error('recoveryCodes')
            <x-kronofit.alert tone="danger" icon="x-circle">{{ $message }}</x-kronofit.alert>
        @enderror

        @if (filled($recoveryCodes))
            <div class="grid gap-1 rounded-md border border-line bg-canvas p-3 font-mono text-sm text-ink sm:grid-cols-2" role="list" aria-label="{{ __('Recovery codes') }}">
                @foreach ($recoveryCodes as $code)
                    <div role="listitem" class="select-text" wire:loading.class="animate-pulse opacity-50">{{ $code }}</div>
                @endforeach
            </div>
            <p class="text-xs text-ink-subtle">
                {{ __('Each recovery code can be used once to access your account and will be removed after use. If you need more, click Regenerate codes above.') }}
            </p>
        @endif
    </div>
</div>
