@php
    $hasPassword = auth()->user()->hasPassword();
@endphp

<x-layouts::auth :title="__('Confirm password')">
    <div class="flex flex-col gap-6">
        <x-auth.header
            :title="$hasPassword ? __('Confirm password') : __('Confirm it is you')"
            :description="$hasPassword ? __('This is a secure area of the application. Please confirm your password before continuing.') : __('This is a secure area of the application. Confirm with your Google account before continuing.')"
        />

        <x-auth.status :status="session('status')" />

        @if (auth()->user()->google_id)
            <x-auth.google route="google.connect" :label="__('Confirm with Google')" />
        @endif

        <x-passkey-verify
            options-route="passkey.confirm-options"
            submit-route="passkey.confirm"
            :label="__('Confirm with passkey')"
            :loading-label="__('Confirming...')"
            :separator="$hasPassword ? __('Or confirm with password') : null"
        />

        @if ($hasPassword)
            <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6">
                @csrf

                <flux:input
                    name="password"
                    :label="__('Password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Password')"
                    viewable
                />

                <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button">
                    {{ __('Confirm') }}
                </flux:button>
            </form>
        @endif
    </div>
</x-layouts::auth>
