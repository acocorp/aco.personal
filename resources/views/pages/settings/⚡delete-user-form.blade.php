<?php

use Livewire\Component;

new class extends Component {}; ?>

<div>
    <x-kronofit.panel :title="__('Delete account')" :description="__('Delete your account and all of its resources')">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-ink-muted">{{ __('Please proceed with caution, this cannot be undone.') }}</p>
            <flux:modal.trigger name="confirm-user-deletion">
                <flux:button variant="danger" size="sm" data-test="delete-user-button">{{ __('Delete account') }}</flux:button>
            </flux:modal.trigger>
        </div>
    </x-kronofit.panel>

    <livewire:pages::settings.delete-user-modal />
</div>
