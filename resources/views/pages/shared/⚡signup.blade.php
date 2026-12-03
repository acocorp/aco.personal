<?php

use App\Actions\Students\SignIn;
use App\Actions\Students\SignUp;
use App\Enums\StudentGoal;
use App\Livewire\Forms;
use App\Models\Membership;
use App\Models\Student;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    public const SIGNUPS_PER_HOUR = 10;

    #[Locked]
    public string $code = '';

    #[Locked]
    public string $trainerName = '';

    public Forms\Signup $form;

    #[Locked]
    public string $state = 'open';

    public function mount(string $code): void
    {
        $membership = Membership::forSignupCode($code);
        abort_if($membership === null, 404);

        $this->code = $code;
        $this->trainerName = (string) $membership->user()->value('name');
    }

    #[Computed]
    public function minor(): bool
    {
        if (blank($this->form->birthDate)) {
            return false;
        }

        try {
            return Date::parse($this->form->birthDate)->age < Student::ADULT_AGE;
        } catch (Throwable) {
            return false;
        }
    }

    public function tellsHealth(): bool
    {
        return in_array($this->form->injuries, SignUp::INJURY_ANSWERS, true);
    }

    public function save(SignUp $signUpStudent, SignIn $signInStudent): void
    {
        if ($this->state !== 'open') {
            return;
        }

        try {
            $validated = $this->form->validate(messages: [
                ...$this->form->messages(),
                'phone.required' => __('Your WhatsApp is how :trainer reaches you.', ['trainer' => $this->trainerName ?: __('your personal trainer')]),
            ]);
        } finally {
            $this->form->captcha = '';
        }

        $key = 'student-signup:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::SIGNUPS_PER_HOUR)) {
            $this->addError('form', __('Too many sign-ups from this connection. Try again in :minutes min.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]));

            return;
        }

        RateLimiter::hit($key, 3600);

        $this->form->password = '';

        if ($this->form->website !== '') {
            $this->state = 'sent';

            return;
        }

        $student = $signUpStudent->handle($this->code, [
            ...$validated,
            'injuries' => $this->tellsHealth() ? $this->form->injuries : null,
            'consent' => true,
        ]);

        if ($student !== null) {
            $signInStudent->handle($student);
        }

        $this->state = $student === null ? 'closed' : 'sent';
    }

    public function render()
    {
        return $this->view()
            ->layout('layouts::public', ['footer' => __('Sent only to your personal trainer, through :app.', ['app' => config('app.name', 'aço.personal')])])
            ->title($this->trainerName !== '' ? __('Sign-up with :trainer', ['trainer' => $this->trainerName]) : __('Sign-up'));
    }
}; ?>

@php
    $firstName = Str::before(Str::squish($form->name), ' ') ?: $form->name;
    $trainer = $trainerName !== '' ? $trainerName : __('your personal trainer');
@endphp

<div class="mx-auto max-w-xl">
    @if ($state === 'sent')
        <div class="space-y-3 py-10 text-center" data-test="signup-sent">
            <flux:icon.check-circle class="mx-auto size-10 text-success" />
            <h1 class="text-xl font-semibold text-ink">{{ __('All set, :name!', ['name' => $firstName]) }}</h1>
            <p class="text-sm text-ink-muted">{{ __(':trainer already has your sign-up. Your workouts show up in your area as soon as they are ready.', ['trainer' => $trainer]) }}</p>
            <div class="pt-3">
                <flux:button variant="primary" icon-trailing="arrow-right" :href="route('student.home')" data-test="signup-area">{{ __('Open my area') }}</flux:button>
            </div>
            <p class="text-xs text-ink-subtle">{{ __('To come back, go to :url and sign in with your WhatsApp and password.', ['url' => preg_replace('#^https?://#', '', route('student.home'))]) }}</p>
        </div>
    @elseif ($state === 'closed')
        <x-aco.alert tone="warning" data-test="signup-closed">
            {{ __('This link no longer works. Ask :trainer for the new one.', ['trainer' => $trainer]) }}
        </x-aco.alert>
    @else
        <header class="space-y-1.5">
            <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]" data-test="signup-title">{{ __('Sign up to train with :trainer', ['trainer' => $trainer]) }}</h1>
            <p class="text-sm text-ink-muted">{{ __('Tell a bit about you. It takes a minute.') }}</p>
        </header>

        <form wire:submit="save" class="mt-8 space-y-8">
            <div aria-hidden="true" class="absolute -left-[9999px] size-px overflow-hidden">
                <label>Website <input type="text" wire:model="form.website" name="website" tabindex="-1" autocomplete="off" /></label>
            </div>

            <div class="space-y-5">
                <flux:input wire:model="form.name" :label="__('Name')" type="text" required autocomplete="name" data-test="signup-name" />

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-aco.date-input wire:model.live="form.birthDate" :label="__('Birth date')" data-test="signup-birth-date" />
                    <flux:input
                        wire:model="form.phone"
                        :label="__('WhatsApp')"
                        required
                        type="tel"
                        inputmode="tel"
                        autocomplete="tel"
                        placeholder="(11) 99999-9999"
                        mask:dynamic="$input.startsWith('+') ? '+999999999999999' : ($input.length > 14 ? '(99) 99999-9999' : '(99) 9999-99999')"
                        data-test="signup-phone"
                    />
                </div>
            </div>

            <div class="space-y-4">
                <x-student.goal-picker :label="__('What are you after?')" size="lg" />

                @if (in_array(StudentGoal::Other->value, $form->goals, true))
                    <flux:input wire:model="form.goal" :label="__('Which one?')" required autocomplete="off" data-test="signup-goal" />
                @endif
            </div>

            <div class="space-y-4">
                <flux:field>
                    <flux:label>{{ __('Do you have any injury, pain or limitation?') }}</flux:label>
                    <div role="radiogroup" aria-label="{{ __('Do you have any injury, pain or limitation?') }}" class="grid grid-cols-3 gap-2" data-test="signup-injuries">
                        @foreach (['no' => __('No'), 'yes' => __('Yes'), 'unsure' => __('Not sure')] as $value => $label)
                            <x-aco.filter-chip as="radio" size="lg" name="injuries" value="{{ $value }}" wire:model.live="form.injuries" wire:key="injuries-{{ $value }}" data-test="signup-injuries-{{ $value }}">{{ $label }}</x-aco.filter-chip>
                        @endforeach
                    </div>
                </flux:field>

                <div class="space-y-4 rounded-lg border border-line bg-surface p-4" data-test="signup-health-block">
                    <flux:checkbox
                        wire:model.live="form.consent"
                        :label="$this->minor
                            ? __('I am the legal guardian and I authorize :trainer to record the student\'s health information', ['trainer' => $trainer])
                            : __('I authorize :trainer to record my health information', ['trainer' => $trainer])"
                        :description="__('Health information is sensitive (LGPD): it is only kept with this authorization, which you can withdraw whenever you want.')"
                        data-test="signup-consent"
                    />

                    @if ($form->consent && $this->tellsHealth())
                        <flux:textarea
                            wire:model="form.health"
                            :label="$form->injuries === 'yes' ? __('What is it?') : __('What do you feel?')"
                            :placeholder="__('e.g., knee pain when squatting, shoulder surgery in 2023')"
                            rows="2"
                            data-test="signup-health"
                        />
                    @endif
                </div>
            </div>

            <div class="space-y-2">
                <flux:input
                    wire:model="form.password"
                    type="password"
                    viewable
                    required
                    autocomplete="new-password"
                    :label="__('Create a password')"
                    :description="__('With your WhatsApp and this password, you see your workouts and agenda whenever you want.')"
                    data-test="signup-password"
                />
            </div>

            <div class="space-y-3">
                <x-aco.turnstile wire:model="form.captcha" />

                @error('form')
                    <x-aco.alert tone="warning" data-test="signup-throttled">{{ $message }}</x-aco.alert>
                @enderror
                <flux:button variant="primary" type="submit" class="w-full" data-test="signup-send">{{ __('Send sign-up') }}</flux:button>
            </div>
        </form>
    @endif
</div>
