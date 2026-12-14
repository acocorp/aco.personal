<?php

use App\Actions\Students\Onboard;
use App\Actions\Students\SetPassword;
use App\Actions\Students\SignIn;
use App\Enums\StudentGoal;
use App\Livewire\Concerns\WithSteps;
use App\Livewire\Forms;
use App\Models\Student;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use WithSteps;

    public const SENDS_PER_MINUTE = 10;

    public const STEPS_PER_MINUTE = 60;

    #[Locked]
    public string $ulid = '';

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $trainerName = '';

    #[Locked]
    public string $login = '';

    #[Locked]
    public bool $renewing = false;

    #[Locked]
    public string $state = 'open';

    public Forms\Signup $form;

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
        $this->trainerName = (string) $found->responsible()->value('name');
        $this->renewing = $found->hasAccess();
        $this->login = (string) ($found->phone ?: $found->email);
        $this->form->name = $found->name;

        if (! $this->renewing) {
            $this->form->phone = (string) $found->phone;
            $this->form->whatsapp = $found->whatsapp;
            $this->form->email = (string) $found->email;
            $this->form->birthDate = (string) $found->birth_date?->toDateString();
            $this->form->goal = (string) $found->goal;
            $this->form->goals = $found->goals->map(fn (StudentGoal $goal) => $goal->value)->values()->all();
        }
    }

    /**
     * @return array<string, list<string>>
     */
    protected function steps(): array
    {
        return [
            'about' => ['name', 'birthDate', 'phone', 'whatsapp', 'email'],
            'goals' => ['goals', 'goal'],
            'consent' => ['consent'],
            'health' => ['injuries', 'health'],
            'password' => ['password'],
        ];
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

    public function next(): void
    {
        if ($this->renewing || $this->throttled('steps', self::STEPS_PER_MINUTE)) {
            return;
        }

        $this->advance($this->messages());
    }

    public function updatedFormInjuries(string $value): void
    {
        if ($value === 'no' && $this->step === 'health') {
            $this->next();
        }
    }

    public function save(Onboard $onboard, SignIn $signIn): void
    {
        if ($this->renewing || $this->state !== 'open' || $this->throttled('sends', self::SENDS_PER_MINUTE)) {
            return;
        }

        try {
            $validated = $this->form->validate(messages: $this->messages());
        } catch (ValidationException $e) {
            $this->backTo($e);

            throw $e;
        }

        $this->finish($onboard->handle($this->ulid, $this->token, [...$validated, 'consent' => true]), $signIn);
    }

    public function renew(SetPassword $setPassword, SignIn $signIn): void
    {
        if (! $this->renewing || $this->state !== 'open' || $this->throttled('sends', self::SENDS_PER_MINUTE)) {
            return;
        }

        $this->form->validate($this->form->rulesFor(['password']));

        $this->finish($setPassword->handle($this->ulid, $this->token, $this->form->password), $signIn);
    }

    private function finish(?Student $student, SignIn $signIn): void
    {
        $this->form->password = '';

        if ($student === null) {
            $this->state = 'closed';

            return;
        }

        $signIn->handle($student);
        $this->dispatch('password-saved');
        $this->state = 'sent';
    }

    private function throttled(string $limit, int $max): bool
    {
        $key = 'student-access-'.$limit.':'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $this->addError('form', __('Too many tries from this connection. Try again in :minutes min.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]));

            return true;
        }

        RateLimiter::hit($key, 60);

        return false;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        $trainer = $this->trainerName ?: __('your personal trainer');

        return [
            ...$this->form->messages(),
            'phone.required_without' => __('Add a phone or an e-mail so :trainer can reach you.', ['trainer' => $trainer]),
        ];
    }

    public function render()
    {
        return $this->view()
            ->layout('layouts::student')
            ->title($this->renewing ? __('New password') : __('Sign-up with :trainer', ['trainer' => $this->trainerName ?: __('your personal trainer')]));
    }
}; ?>

@php
    $firstName = Str::before(Str::squish($form->name), ' ') ?: $form->name;
    $trainer = $trainerName !== '' ? $trainerName : __('your personal trainer');
    [$title, $description] = match ($step) {
        'about' => [__('About you'), __('Check what :trainer has and fill in the rest. It takes a minute.', ['trainer' => $trainer])],
        'goals' => [__('What are you after?'), __('Tick as many as apply.')],
        'consent' => [__('Your authorization'), __('Health information is sensitive (LGPD): it is only kept with this authorization, which you can withdraw whenever you want.')],
        'health' => [__('Do you have any injury, pain or limitation?'), __('It helps :trainer build a safe workout for you.', ['trainer' => $trainer])],
        default => [__('Create a password'), __('With it, you see your workouts and agenda whenever you want.')],
    };
@endphp

<div>
    @if ($state === 'sent')
        <div class="space-y-3 py-10 text-center" data-test="access-sent">
            <flux:icon.check-circle class="mx-auto size-10 text-success" />
            <h1 class="text-xl font-semibold text-ink">{{ $renewing ? __('New password saved, :name!', ['name' => $firstName]) : __('All set, :name!', ['name' => $firstName]) }}</h1>
            <p class="text-sm text-ink-muted">
                {{ $renewing
                    ? __('Use it from now on to see your workouts.')
                    : __(':trainer already has your sign-up. Your workouts show up in your area as soon as they are ready.', ['trainer' => $trainer]) }}
            </p>
            <div class="pt-3">
                <flux:button variant="primary" icon-trailing="arrow-right" :href="route('student.home')" data-test="access-area">{{ __('Open my area') }}</flux:button>
            </div>
            <p class="text-xs text-ink-subtle">{{ __('To come back, go to :url and sign in with your WhatsApp, phone or e-mail and your password.', ['url' => preg_replace('#^https?://#', '', route('student.home'))]) }}</p>
        </div>
    @elseif ($state === 'closed')
        <x-aco.alert tone="warning" data-test="access-closed">
            {{ __('This link no longer works. Ask :trainer for a new one.', ['trainer' => $trainer]) }}
        </x-aco.alert>
    @elseif ($renewing)
        <header class="space-y-1.5">
            <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]" data-test="access-title">{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
            <p class="text-sm text-ink-muted">{{ __('Create a new password to see your workouts again.') }}</p>
        </header>

        <form wire:submit="renew" class="mt-8 space-y-6" data-test="access-renew">
            @if ($login !== '')
                <p class="text-sm text-ink-muted">{{ __('You sign in with :login.', ['login' => $login]) }}</p>
            @endif

            <x-aco.new-password wire:model="form.password" :label="__('New password')" :username="$login" data-test="access-password" />

            @error('form')
                <x-aco.alert tone="warning" data-test="access-throttled">{{ $message }}</x-aco.alert>
            @enderror

            <flux:button variant="primary" type="submit" class="w-full" data-test="access-save">{{ __('Save and open my area') }}</flux:button>
        </form>
    @else
        <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]" data-test="access-title">{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
        <p class="mt-1.5 text-sm text-ink-muted">{{ __('Finish your sign-up to train with :trainer.', ['trainer' => $trainer]) }}</p>

        <x-aco.steps class="mt-6" :current="$this->stepNumber()" :total="count($this->steps())" />

        <x-aco.step
            class="mt-8"
            :name="$step"
            :title="$title"
            :description="$description"
            :icon="$step === 'consent' ? 'shield-check' : null"
            :action="$step === 'password' ? 'save' : 'next'"
            :label="$step === 'password' ? __('Send sign-up') : null"
            :back="$step !== 'about'"
        >
            @if ($step === 'about')
                <div class="space-y-5">
                    @include('pages.students.fields.who', ['own' => true])
                </div>
            @elseif ($step === 'goals')
                <x-student.goal-picker size="lg" />

                @if (in_array(StudentGoal::Other->value, $form->goals, true))
                    <flux:input wire:model="form.goal" :label="__('Which one?')" required autocomplete="off" data-test="access-goal" />
                @endif
            @elseif ($step === 'consent')
                <div class="rounded-lg border border-line-strong bg-surface p-4">
                    <flux:checkbox
                        wire:model="form.consent"
                        :label="$this->minor
                            ? __('I am the legal guardian and I authorize :trainer to record the student\'s health information', ['trainer' => $trainer])
                            : __('I authorize :trainer to record my health information', ['trainer' => $trainer])"
                        data-test="access-consent"
                    />
                </div>
            @elseif ($step === 'health')
                <div>
                    <div role="radiogroup" aria-label="{{ $title }}" class="grid grid-cols-2 gap-2" data-test="access-injuries">
                        @foreach (['no' => [__('No'), 'hand-thumb-up'], 'yes' => [__('Yes'), 'hand-raised']] as $value => [$label, $icon])
                            <x-aco.filter-chip as="radio" size="lg" :icon="$icon" name="injuries" value="{{ $value }}" wire:model.live="form.injuries" wire:key="injuries-{{ $value }}" data-test="access-injuries-{{ $value }}">{{ $label }}</x-aco.filter-chip>
                        @endforeach
                    </div>
                    <flux:error name="form.injuries" />
                </div>

                @if ($form->injuries === 'yes')
                    <flux:textarea
                        wire:model="form.health"
                        :label="__('What is it?')"
                        :placeholder="__('e.g., knee pain when squatting, shoulder surgery in 2023')"
                        rows="3"
                        required
                        x-init="$el.focus()"
                        data-test="access-health"
                    />
                @endif
            @else
                <x-aco.new-password wire:model="form.password" :label="__('Password')" :username="$form->phone ?: $form->email" data-test="access-password" />
            @endif

            @error('form')
                <x-aco.alert tone="warning" data-test="access-throttled">{{ $message }}</x-aco.alert>
            @enderror
        </x-aco.step>
    @endif
</div>
