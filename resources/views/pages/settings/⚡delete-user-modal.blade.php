<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        tap(Auth::user(), $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<x-aco.dialog
    name="confirm-user-deletion"
    :title="__('Are you sure you want to delete your account?')"
    :description="__('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.')"
    :show="$errors->isNotEmpty()"
    focusable
>
    <form method="POST" wire:submit="deleteUser">
        @if (auth()->user()->hasPassword())
            <flux:input wire:model="password" :label="__('Password')" type="password" viewable />
        @else
            <x-aco.alert tone="warning" data-test="delete-user-needs-password">{{ __('You sign in with Google. Create a password in Security first, then use it here.') }}</x-aco.alert>
        @endif

        <x-aco.form-actions>
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            @if (auth()->user()->hasPassword())
                <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">{{ __('Delete account') }}</flux:button>
            @endif
        </x-aco.form-actions>
    </form>
</x-aco.dialog>
