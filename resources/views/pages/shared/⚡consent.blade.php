<?php

use App\Actions\Students\GiveConsentThroughLink;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public string $token = '';

    #[Locked]
    public string $studentName = '';

    #[Locked]
    public string $trainerName = '';

    #[Locked]
    public bool $minor = false;

    public bool $consent = false;

    #[Locked]
    public string $state = 'open';

    public function mount(string $token): void
    {
        $student = GiveConsentThroughLink::studentFor($token);
        abort_if($student === null, 404);

        $this->token = $token;
        $this->studentName = $student->name;
        $this->trainerName = (string) $student->trainer()->value('name');
        $this->minor = $student->isMinor();
        $this->state = $student->consent_at === null ? 'open' : 'sent';
    }

    public function save(GiveConsentThroughLink $giveConsent): void
    {
        if ($this->state !== 'open') {
            return;
        }

        $this->validate([
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => __('Tick the authorization to send it.'),
        ]);

        $student = $giveConsent->handle($this->token);

        $this->state = $student === null ? 'closed' : 'sent';
    }

    public function render()
    {
        return $this->view()
            ->layout('layouts::public', ['footer' => __('Sent only to your personal trainer, through :app.', ['app' => config('app.name', 'aço.personal')])])
            ->title(__('Health information authorization'));
    }
}; ?>

@php
    $firstName = Str::before(Str::squish($studentName), ' ') ?: $studentName;
    $trainer = $trainerName !== '' ? $trainerName : __('your personal trainer');
@endphp

<div class="mx-auto max-w-xl">
    @if ($state === 'sent')
        <div class="space-y-3 py-10 text-center" data-test="consent-sent">
            <flux:icon.check-circle class="mx-auto size-10 text-success" />
            <h1 class="text-xl font-semibold text-ink">{{ __('All set, :name!', ['name' => $firstName]) }}</h1>
            <p class="text-sm text-ink-muted">{{ __(':trainer already has the authorization. You can close this page.', ['trainer' => $trainer]) }}</p>
        </div>
    @elseif ($state === 'closed')
        <x-aco.alert tone="warning" data-test="consent-closed">
            {{ __('This link no longer works. Ask :trainer for a new one.', ['trainer' => $trainer]) }}
        </x-aco.alert>
    @else
        <header class="space-y-1.5">
            <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]" data-test="consent-title">{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
            <p class="text-sm text-ink-muted">
                {{ $minor
                    ? __(':trainer asks the legal guardian of :name for the authorization to record their health information, such as injuries, pain and limitations, and take it into account in the workouts.', ['trainer' => $trainer, 'name' => $firstName])
                    : __(':trainer asks for your authorization to record your health information, such as injuries, pain and limitations, and take it into account in your workouts.', ['trainer' => $trainer]) }}
            </p>
        </header>

        <form wire:submit="save" class="mt-8 space-y-6">
            <div class="rounded-lg border border-line bg-surface p-4">
                <flux:checkbox
                    wire:model="consent"
                    :label="$minor
                        ? __('I am the legal guardian and I authorize :trainer to record the student\'s health information', ['trainer' => $trainer])
                        : __('I authorize :trainer to record my health information', ['trainer' => $trainer])"
                    :description="__('Health information is sensitive (LGPD): it is only kept with this authorization, which you can withdraw whenever you want.')"
                    data-test="consent-checkbox"
                />
            </div>

            <flux:button variant="primary" type="submit" class="w-full" data-test="consent-send">{{ __('Authorize') }}</flux:button>
        </form>
    @endif
</div>
