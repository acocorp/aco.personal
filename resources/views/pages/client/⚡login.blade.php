<?php

use App\Actions\Clients\FindByLogin;
use App\Actions\Clients\SignIn;
use App\Rules\Turnstile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component {
    public const ATTEMPTS_PER_MINUTE = 5;

    public string $contact = '';

    public string $password = '';

    public string $captcha = '';

    public function mount(): void
    {
        if (Auth::guard('client')->check()) {
            $this->redirectRoute('client.home');
        }
    }

    public function login(FindByLogin $findClients, SignIn $signIn): void
    {
        try {
            $this->validate([
                'contact' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string'],
                'captcha' => [new Turnstile],
            ]);
        } finally {
            $this->captcha = '';
        }

        $key = 'client-login:'.implode(':', FindByLogin::key($this->contact) ?? ['', '']).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS_PER_MINUTE)) {
            $this->password = '';

            throw ValidationException::withMessages(['contact' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $clients = $findClients->handle($this->contact, $this->password);
        $this->password = '';

        if ($clients->isEmpty()) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['password' => __('Contact or password do not match.')]);
        }

        RateLimiter::clear($key);

        if ($clients->count() === 1) {
            $signIn->handle($clients->sole());
            $this->redirectRoute('client.home');

            return;
        }

        session()->regenerate();
        session()->put(SignIn::PROFILES, $clients->pluck('id')->all());
        $this->redirectRoute('client.profiles');
    }

    public function render()
    {
        return $this->view()->layout('layouts::client')->title(__('Sign in'));
    }
}; ?>

<div class="space-y-8">
    <header class="space-y-1.5">
        <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]">{{ __('Your workouts') }}</h1>
        <p class="text-sm text-ink-muted">{{ __('Sign in with your WhatsApp, phone or e-mail and the password you created.') }}</p>
    </header>

    <form wire:submit="login" class="space-y-5">
        <flux:input
            wire:model="contact"
            :label="__('WhatsApp, phone or e-mail')"
            type="text"
            autocomplete="username"
            autocapitalize="none"
            spellcheck="false"
            required
            autofocus
            data-test="client-login-contact"
        />
        <flux:input wire:model="password" :label="__('Password')" type="password" viewable required autocomplete="current-password" data-test="client-login-password" />

        <x-aco.turnstile wire:model="captcha" />

        <flux:button variant="primary" type="submit" class="w-full" data-test="client-login-submit">{{ __('Sign in') }}</flux:button>
    </form>

    <p class="flex items-start gap-2 text-xs text-ink-subtle">
        <flux:icon.information-circle variant="micro" class="mt-px size-3.5 shrink-0" />
        {{ __('No password yet, or forgot it? Ask your personal trainer for an access link.') }}
    </p>
</div>
