<?php

use App\Actions\Students\CompleteStudentSignup;
use App\Concerns\StudentValidationRules;
use App\Enums\StudentGoal;
use App\Models\Student;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The sign-up form behind an invited student's link: no login, the token is the
 * key. One short page, mostly taps: who they are (name and WhatsApp come as the
 * personal typed them), their goals, and whether they have an injury, pain or
 * limitation. Only a yes (or not sure) asks the consent to record it (the legal
 * guardian's, when a minor), and only then the details; a no records nothing about
 * health. Sending it makes the student Active and closes the link for good. A
 * wrong, expired or used link is a 404, like every other share link.
 */
new class extends Component {
    use StudentValidationRules;

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $personalName = '';

    public string $name = '';

    public string $phone = '';

    public string $birthDate = '';

    /** Says what Other is; the details of the other goals are for the personal to ask. */
    public string $goal = '';

    /** @var list<string> Ticked StudentGoal values. */
    public array $goals = [];

    /** no, yes or unsure, to "any injury, pain or limitation?"; '' before answering. */
    public string $injuries = '';

    public bool $consent = false;

    public string $guardianName = '';

    public string $health = '';

    /** sent after a successful submit; closed when the link stopped working while the form was open. */
    #[Locked]
    public string $state = 'open';

    public function mount(string $token): void
    {
        $student = CompleteStudentSignup::invitedStudent($token);
        abort_if($student === null, 404);

        $this->token = $token;
        $this->personalName = (string) $student->personal()->value('name');
        $this->name = $student->name;
        $this->phone = (string) $student->phone;
        $this->birthDate = (string) $student->birth_date?->toDateString();
        $this->goal = (string) $student->goal;
        $this->goals = $student->goals->map(fn (StudentGoal $goal) => $goal->value)->values()->all();
    }

    /**
     * Under ADULT_AGE by the birth date typed so far: then the legal guardian consents.
     */
    #[Computed]
    public function minor(): bool
    {
        if (blank($this->birthDate)) {
            return false;
        }

        try {
            return Date::parse($this->birthDate)->age < Student::ADULT_AGE;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * A yes or a not sure: there is something about health to tell.
     */
    public function tellsHealth(): bool
    {
        return in_array($this->injuries, CompleteStudentSignup::INJURY_ANSWERS, true);
    }

    public function save(CompleteStudentSignup $completeSignup): void
    {
        if ($this->state !== 'open') {
            return;
        }

        $validated = $this->validate([
            ...$this->studentDetailsRules($this->goals),
            'injuries' => ['nullable', Rule::in(['no', ...CompleteStudentSignup::INJURY_ANSWERS])],
            'consent' => ['boolean'],
            'guardianName' => [Rule::requiredIf($this->tellsHealth() && $this->consent && $this->minor), 'nullable', 'string', 'max:255'],
            'health' => ['nullable', 'string', 'max:2000'],
        ], $this->studentMessages());

        $student = $completeSignup->handle($this->token, [
            ...$validated,
            'injuries' => $this->tellsHealth() ? $this->injuries : null,
            'consent' => $this->tellsHealth() && (bool) $validated['consent'],
        ]);

        $this->state = $student === null ? 'closed' : 'sent';
    }

    public function render()
    {
        return $this->view()
            ->layout('layouts::public', ['footer' => __('Sent only to your personal trainer, through :app.', ['app' => config('app.name', 'aço.personal')])])
            ->title(__('Sign-up'));
    }
}; ?>

@php
    $firstName = Str::before(Str::squish($name), ' ') ?: $name;
    $personal = $personalName !== '' ? $personalName : __('your personal trainer');
@endphp

<div class="mx-auto max-w-xl">
    @if ($state === 'sent')
        <div class="space-y-3 py-10 text-center" data-test="signup-sent">
            <flux:icon.check-circle class="mx-auto size-10 text-success" />
            <h1 class="text-xl font-semibold text-ink">{{ __('All set, :name!', ['name' => $firstName]) }}</h1>
            <p class="text-sm text-ink-muted">{{ __(':personal already has your sign-up. You can close this page.', ['personal' => $personal]) }}</p>
        </div>
    @elseif ($state === 'closed')
        <x-aco.alert tone="warning" data-test="signup-closed">
            {{ __('This link no longer works. Ask :personal for a new one.', ['personal' => $personal]) }}
        </x-aco.alert>
    @else
        <header class="space-y-1.5">
            <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]" data-test="signup-title">{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
            <p class="text-sm text-ink-muted">{{ __(':personal wants to get to know you. It takes a minute.', ['personal' => $personal]) }}</p>
        </header>

        <form wire:submit="save" class="mt-8 space-y-8">
            <div class="space-y-5">
                <flux:input wire:model="name" :label="__('Name')" type="text" required autocomplete="name" data-test="signup-name" />

                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input wire:model.live="birthDate" :label="__('Birth date')" type="date" autocomplete="bday" data-test="signup-birth-date" />
                    <flux:input
                        wire:model="phone"
                        :label="__('WhatsApp')"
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

                @if (in_array(StudentGoal::Other->value, $goals, true))
                    <flux:input wire:model="goal" :label="__('Which one?')" required autocomplete="off" data-test="signup-goal" />
                @endif
            </div>

            <div class="space-y-4">
                <flux:field>
                    <flux:label>{{ __('Do you have any injury, pain or limitation?') }}</flux:label>
                    <div role="radiogroup" aria-label="{{ __('Do you have any injury, pain or limitation?') }}" class="grid grid-cols-3 gap-2" data-test="signup-injuries">
                        @foreach (['no' => __('No'), 'yes' => __('Yes'), 'unsure' => __('Not sure')] as $value => $label)
                            <x-aco.filter-chip as="radio" size="lg" name="injuries" value="{{ $value }}" wire:model.live="injuries" wire:key="injuries-{{ $value }}" data-test="signup-injuries-{{ $value }}">{{ $label }}</x-aco.filter-chip>
                        @endforeach
                    </div>
                </flux:field>

                @if ($this->tellsHealth())
                    {{-- Consent first, then the details: nothing about health is typed before the student agrees to it being kept. --}}
                    <div class="space-y-4 rounded-lg border border-line bg-surface p-4" data-test="signup-health-block">
                        <flux:checkbox
                            wire:model.live="consent"
                            :label="$this->minor
                                ? __('I am the legal guardian and I authorize :personal to record the student\'s health information', ['personal' => $personal])
                                : __('I authorize :personal to record my health information', ['personal' => $personal])"
                            :description="__('Health information is sensitive (LGPD): it is only kept with this authorization, which you can withdraw whenever you want.')"
                            data-test="signup-consent"
                        />

                        @if ($consent)
                            @if ($this->minor)
                                <flux:input wire:model="guardianName" :label="__('Legal guardian\'s name')" required autocomplete="off" data-test="signup-guardian" />
                            @endif

                            <flux:textarea
                                wire:model="health"
                                :label="$injuries === 'yes' ? __('What is it?') : __('What do you feel?')"
                                :placeholder="__('e.g., knee pain when squatting, shoulder surgery in 2023')"
                                rows="2"
                                data-test="signup-health"
                            />
                        @else
                            <p class="text-xs text-ink-subtle">{{ __('Without it, nothing about your health is kept: tell :personal in person.', ['personal' => $personal]) }}</p>
                        @endif
                    </div>
                @endif
            </div>

            <flux:button variant="primary" type="submit" class="w-full" data-test="signup-send">{{ __('Send sign-up') }}</flux:button>
        </form>
    @endif
</div>
