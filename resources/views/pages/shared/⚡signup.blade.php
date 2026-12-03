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
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    public const SIGNUPS_PER_HOUR = 10;

    public const SENDS_PER_MINUTE = 10;

    public const STEPS_PER_MINUTE = 60;

    #[Locked]
    public string $code = '';

    #[Locked]
    public string $trainerName = '';

    public Forms\Signup $form;

    #[Locked]
    public string $state = 'open';

    #[Locked]
    public string $step = 'about';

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

    public function next(): void
    {
        if ($this->throttled('steps', self::STEPS_PER_MINUTE, 60)) {
            return;
        }

        $this->form->validate($this->form->rulesOf($this->step), $this->messages());
        $this->step = Forms\Signup::move($this->step, 1);
    }

    public function back(): void
    {
        $this->step = Forms\Signup::move($this->step, -1);
    }

    public function updatedFormInjuries(string $value): void
    {
        if ($value === 'no' && $this->step === 'health') {
            $this->next();
        }
    }

    public function save(SignUp $signUpStudent, SignIn $signInStudent): void
    {
        if ($this->state !== 'open' || $this->throttled('sends', self::SENDS_PER_MINUTE, 60)) {
            return;
        }

        try {
            $validated = $this->form->validate(messages: $this->messages());
        } catch (ValidationException $e) {
            $this->step = Forms\Signup::stepOf((string) array_key_first($e->errors())) ?? $this->step;

            throw $e;
        } finally {
            $this->form->captcha = '';
        }

        if ($this->throttled('signups', self::SIGNUPS_PER_HOUR, 3600)) {
            return;
        }

        $this->form->password = '';

        if ($this->form->website !== '') {
            $this->state = 'sent';

            return;
        }

        $student = $signUpStudent->handle($this->code, [
            ...$validated,
            'consent' => true,
        ]);

        if ($student !== null) {
            $signInStudent->handle($student);
            $this->dispatch('password-saved');
        }

        $this->state = $student === null ? 'closed' : 'sent';
    }

    private function throttled(string $limit, int $max, int $seconds): bool
    {
        $key = 'student-signup-'.$limit.':'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $this->addError('form', __('Too many tries from this connection. Try again in :minutes min.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]));

            return true;
        }

        RateLimiter::hit($key, $seconds);

        return false;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            ...$this->form->messages(),
            'phone.required' => __('Your WhatsApp is how :trainer reaches you.', ['trainer' => $this->trainerName ?: __('your personal trainer')]),
        ];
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
    $steps = array_keys(Forms\Signup::STEPS);
    $last = $step === end($steps);
    [$title, $description] = match ($step) {
        'about' => [__('About you'), __('Tell a bit about you. It takes a minute.')],
        'goals' => [__('What are you after?'), __('Tick as many as apply.')],
        'consent' => [__('Your authorization'), __('Health information is sensitive (LGPD): it is only kept with this authorization, which you can withdraw whenever you want.')],
        'health' => [__('Do you have any injury, pain or limitation?'), __('It helps :trainer build a safe workout for you.', ['trainer' => $trainer])],
        default => [__('Create a password'), __('With your WhatsApp and this password, you see your workouts and agenda whenever you want.')],
    };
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
        <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]" data-test="signup-title">{{ __('Sign up to train with :trainer', ['trainer' => $trainer]) }}</h1>

        <x-aco.steps class="mt-6" :current="array_search($step, $steps, true) + 1" :total="count($steps)" />

        <form
            wire:key="signup-{{ $step }}"
            wire:submit="{{ $last ? 'save' : 'next' }}"
            class="mt-8 transition-[opacity,translate] duration-300 ease-fluid starting:translate-y-1 starting:opacity-0 motion-reduce:transition-none"
            data-test="signup-step-{{ $step }}"
        >
            <div aria-hidden="true" class="absolute -left-[9999px] size-px overflow-hidden">
                <label>Website <input type="text" wire:model="form.website" name="website" tabindex="-1" autocomplete="off" /></label>
            </div>

            <div class="space-y-6">
                <header class="space-y-1.5">
                    @if ($step === 'consent')
                        <span class="mb-4 grid size-12 place-items-center rounded-full bg-selected text-ink">
                            <flux:icon.shield-check />
                        </span>
                    @endif
                    <h2 class="text-lg font-semibold text-ink">{{ $title }}</h2>
                    <p class="text-sm text-ink-muted">{{ $description }}</p>
                </header>

                @if ($step === 'about')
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
                @elseif ($step === 'goals')
                    <x-student.goal-picker size="lg" />

                    @if (in_array(StudentGoal::Other->value, $form->goals, true))
                        <flux:input wire:model="form.goal" :label="__('Which one?')" required autocomplete="off" data-test="signup-goal" />
                    @endif
                @elseif ($step === 'consent')
                    <div class="rounded-lg border border-line-strong bg-surface p-4">
                        <flux:checkbox
                            wire:model="form.consent"
                            :label="$this->minor
                                ? __('I am the legal guardian and I authorize :trainer to record the student\'s health information', ['trainer' => $trainer])
                                : __('I authorize :trainer to record my health information', ['trainer' => $trainer])"
                            data-test="signup-consent"
                        />
                    </div>
                @elseif ($step === 'health')
                    <div>
                        <div role="radiogroup" aria-label="{{ $title }}" class="grid grid-cols-2 gap-2" data-test="signup-injuries">
                            @foreach (['no' => [__('No'), 'hand-thumb-up'], 'yes' => [__('Yes'), 'hand-raised']] as $value => [$label, $icon])
                                <x-aco.filter-chip as="radio" size="lg" :icon="$icon" name="injuries" value="{{ $value }}" wire:model.live="form.injuries" wire:key="injuries-{{ $value }}" data-test="signup-injuries-{{ $value }}">{{ $label }}</x-aco.filter-chip>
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
                            data-test="signup-health"
                        />
                    @endif
                @else
                    <x-aco.new-password wire:model="form.password" :label="__('Password')" :username="$form->phone" data-test="signup-password" />

                    <x-aco.turnstile wire:model="form.captcha" />
                @endif

                @error('form')
                    <x-aco.alert tone="warning" data-test="signup-throttled">{{ $message }}</x-aco.alert>
                @enderror
            </div>

            <x-aco.form-actions>
                @if ($step !== $steps[0])
                    <flux:button variant="ghost" icon="arrow-left" wire:click="back" class="me-auto" data-test="signup-back">{{ __('Back') }}</flux:button>
                @endif

                @if ($last)
                    <flux:button variant="primary" type="submit" class="max-sm:grow" data-test="signup-send">{{ __('Send sign-up') }}</flux:button>
                @else
                    <flux:button variant="primary" type="submit" icon-trailing="arrow-right" class="max-sm:grow" data-test="signup-next">{{ __('Continue') }}</flux:button>
                @endif
            </x-aco.form-actions>
        </form>
    @endif
</div>
