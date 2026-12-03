<?php

use App\Actions\Students\SetPassword;
use App\Actions\Students\SignIn;
use App\Models\Student;
use App\Rules\PhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public string $ulid = '';

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $firstName = '';

    #[Locked]
    public string $trainerName = '';

    #[Locked]
    public bool $renewing = false;

    #[Locked]
    public string $state = 'open';

    public string $phone = '';

    public string $password = '';

    public function mount(string $student, string $token): void
    {
        $found = SetPassword::studentFor($student, $token);

        if ($found === null) {
            abort_unless(Auth::guard('student')->check(), 404);
            $this->redirectRoute('student.home');

            return;
        }

        $this->ulid = $student;
        $this->token = $token;
        $this->firstName = Str::before($found->name, ' ') ?: $found->name;
        $this->trainerName = (string) $found->trainer()->value('name');
        $this->renewing = $found->hasAccess();
        $this->phone = (string) $found->phone;
    }

    public function save(SetPassword $setPassword, SignIn $signIn): void
    {
        $this->validate([
            'phone' => ['required', 'string', 'max:30', new PhoneNumber],
            'password' => ['required', 'string', Password::min(Student::PASSWORD_MIN_LENGTH)],
        ]);

        $student = $setPassword->handle($this->ulid, $this->token, $this->phone, $this->password);
        $this->password = '';

        if ($student === null) {
            $this->state = 'closed';

            return;
        }

        $signIn->handle($student);
        $this->redirectRoute('student.home');
    }

    public function render()
    {
        return $this->view()->layout('layouts::student')->title($this->renewing ? __('New password') : __('Create your password'));
    }
}; ?>

@php
    $trainer = $trainerName !== '' ? $trainerName : __('your personal trainer');
@endphp

<div class="space-y-8">
    @if ($state === 'closed')
        <x-aco.alert tone="warning" data-test="access-closed">
            {{ __('This link no longer works. Ask :trainer for a new one.', ['trainer' => $trainer]) }}
        </x-aco.alert>
    @else
        <header class="space-y-1.5">
            <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]" data-test="access-title">{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
            <p class="text-sm text-ink-muted">
                {{ $renewing
                    ? __('Create a new password to see your workouts again.')
                    : __('Create your password to see the workouts and the agenda :trainer sets for you.', ['trainer' => $trainer]) }}
            </p>
        </header>

        <form wire:submit="save" class="space-y-5">
            <flux:input
                wire:model="phone"
                :label="__('WhatsApp')"
                :description="__('You sign in with it.')"
                type="tel"
                inputmode="tel"
                autocomplete="username"
                required
                placeholder="(11) 99999-9999"
                mask:dynamic="$input.startsWith('+') ? '+999999999999999' : ($input.length > 14 ? '(99) 99999-9999' : '(99) 9999-99999')"
                data-test="access-phone"
            />
            <flux:input
                wire:model="password"
                :label="$renewing ? __('New password') : __('Create a password')"
                :description="__('At least :count characters.', ['count' => App\Models\Student::PASSWORD_MIN_LENGTH])"
                type="password"
                viewable
                required
                autocomplete="new-password"
                data-test="access-password"
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="access-save">{{ __('Save and open my area') }}</flux:button>
        </form>
    @endif
</div>
