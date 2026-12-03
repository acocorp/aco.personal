<?php

use App\Actions\Students\FindByLogin;
use App\Actions\Students\SignIn;
use App\Models\Student;
use App\Rules\PhoneNumber;
use App\Rules\Turnstile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component {
    public const ATTEMPTS_PER_MINUTE = 5;

    public string $phone = '';

    public string $password = '';

    public string $captcha = '';

    public function mount(): void
    {
        if (Auth::guard('student')->check()) {
            $this->redirectRoute('student.home');
        }
    }

    public function login(FindByLogin $findStudents, SignIn $signIn): void
    {
        try {
            $this->validate([
                'phone' => ['required', 'string', 'max:30', new PhoneNumber],
                'password' => ['required', 'string'],
                'captcha' => [new Turnstile],
            ]);
        } finally {
            $this->captcha = '';
        }

        $key = 'student-login:'.Student::phoneDigits($this->phone).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS_PER_MINUTE)) {
            $this->password = '';

            throw ValidationException::withMessages(['phone' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $students = $findStudents->handle($this->phone, $this->password);
        $this->password = '';

        if ($students->isEmpty()) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['password' => __('WhatsApp or password do not match.')]);
        }

        RateLimiter::clear($key);

        if ($students->count() === 1) {
            $signIn->handle($students->sole());
            $this->redirectRoute('student.home');

            return;
        }

        session()->regenerate();
        session()->put(SignIn::PROFILES, $students->pluck('id')->all());
        $this->redirectRoute('student.profiles');
    }

    public function render()
    {
        return $this->view()->layout('layouts::student')->title(__('Sign in'));
    }
}; ?>

<div class="space-y-8">
    <header class="space-y-1.5">
        <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]">{{ __('Your workouts') }}</h1>
        <p class="text-sm text-ink-muted">{{ __('Sign in with your WhatsApp and the password you created.') }}</p>
    </header>

    <form wire:submit="login" class="space-y-5">
        <flux:input
            wire:model="phone"
            :label="__('WhatsApp')"
            type="tel"
            inputmode="tel"
            autocomplete="username"
            required
            autofocus
            placeholder="(11) 99999-9999"
            mask:dynamic="$input.startsWith('+') ? '+999999999999999' : ($input.length > 14 ? '(99) 99999-9999' : '(99) 9999-99999')"
            data-test="student-login-phone"
        />
        <flux:input wire:model="password" :label="__('Password')" type="password" viewable required autocomplete="current-password" data-test="student-login-password" />

        <x-aco.turnstile wire:model="captcha" />

        <flux:button variant="primary" type="submit" class="w-full" data-test="student-login-submit">{{ __('Sign in') }}</flux:button>
    </form>

    <p class="flex items-start gap-2 text-xs text-ink-subtle">
        <flux:icon.information-circle variant="micro" class="mt-px size-3.5 shrink-0" />
        {{ __('No password yet, or forgot it? Ask your personal trainer for an access link.') }}
    </p>
</div>
