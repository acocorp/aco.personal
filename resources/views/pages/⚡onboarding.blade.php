<?php

use App\Actions\Teams\Accept;
use App\Actions\Teams\Create;
use App\Enums\OnboardingStep;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Rules\TeamName;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public bool $saved = false;

    public string $teamName = '';

    public function mount(): void
    {
        if (OnboardingStep::current($this->user()) === OnboardingStep::Team && $this->user()->fallbackTeam()) {
            $this->user()->resetTeam();
        }

        $this->finishIfDone();
    }

    #[Computed]
    public function step(): ?OnboardingStep
    {
        return OnboardingStep::current($this->user());
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function codes(): array
    {
        return $this->user()->hasEnabledTwoFactorAuthentication() ? $this->user()->recoveryCodes() : [];
    }

    /**
     * @return Collection<int, TeamInvitation>
     */
    #[Computed]
    public function invitations(): Collection
    {
        return TeamInvitation::query()->with(['inviter', 'team'])->pendingFor($this->user())->latest()->get();
    }

    public function setup(): void
    {
        $this->dispatch('start-two-factor-setup');

        Flux::modal('two-factor-setup-modal')->show();
    }

    #[On('two-factor-enabled')]
    public function enabled(): void
    {
        $this->advance();
    }

    public function saveRecovery(): void
    {
        $this->validate(['saved' => 'accepted'], ['saved.accepted' => __('Confirm that you saved the codes before going on.')]);

        $this->user()->forceFill(['recovery_saved_at' => now()])->save();

        $this->advance();
    }

    public function createTeam(Create $create): void
    {
        $this->validate(['teamName' => ['required', 'string', 'max:255', new TeamName]]);

        $create->handle($this->user(), $this->teamName);

        $this->advance();
    }

    public function join(string $code, Accept $accept): void
    {
        $accept->handle($this->user(), $code);

        $this->advance();
    }

    public function student(): void
    {
        $this->user()->forceFill(['onboarded_at' => now()])->save();

        $this->redirectRoute('students.create', ['current_team' => $this->user()->currentTeam?->slug], navigate: true);
    }

    public function skip(): void
    {
        $this->user()->forceFill(['onboarded_at' => now()])->save();

        $this->finishIfDone();
    }

    private function advance(): void
    {
        unset($this->step);

        $this->finishIfDone();
    }

    private function finishIfDone(): void
    {
        if ($this->step === null) {
            $this->redirectRoute('dashboard', ['current_team' => $this->user()->currentTeam?->slug], navigate: true);
        }
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render()
    {
        return $this->view()->layout('layouts::auth')->title(__('Set up your account'));
    }
}; ?>

@php
    $step = $this->step;
    $firstName = Str::before(Str::squish(auth()->user()->name), ' ');
@endphp

<div class="flex flex-col gap-6" data-test="onboarding">
    <header class="space-y-1.5">
        <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]">{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
        <p class="text-sm text-ink-muted">{{ __('A few steps and your account is ready. If you leave, you pick up where you stopped.') }}</p>
    </header>

    @if ($step)
        <x-aco.steps :current="$step->number()" :total="count(App\Enums\OnboardingStep::cases())" />

        @switch($step)
            @case(App\Enums\OnboardingStep::TwoFactor)
                <x-aco.step
                    :name="$step->value"
                    icon="shield-check"
                    :title="__('Protect your account')"
                    :description="__('Your account holds your students\' health data, so a password alone is not enough. Turn on two-factor authentication.')"
                    action="setup"
                    :label="__('Enable 2FA')"
                    :back="false"
                >
                    <p class="text-sm text-ink-muted">{{ __('You need an authenticator app on your phone, like Google Authenticator, Microsoft Authenticator or 1Password. You scan a QR code and type the code the app shows.') }}</p>
                </x-aco.step>
                @break

            @case(App\Enums\OnboardingStep::Recovery)
                <x-aco.step
                    :name="$step->value"
                    icon="key"
                    :title="__('Save your recovery codes')"
                    :description="__('If you lose your phone, each code gets you in once instead of the app code. Without them, you are locked out of your account.')"
                    action="saveRecovery"
                    :back="false"
                >
                    <div class="space-y-3" x-data="{ codes: @js($this->codes), copied: @js(__('Codes copied.')) }">
                        <div class="grid grid-cols-2 gap-x-4 gap-y-1.5 rounded-md border border-line bg-surface-2 p-3 font-mono text-xs text-ink" role="list" aria-label="{{ __('Recovery codes') }}" data-test="onboarding-codes">
                            @foreach ($this->codes as $code)
                                <div role="listitem" class="select-all">{{ $code }}</div>
                            @endforeach
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <flux:button size="sm" icon="clipboard-document" x-on:click="navigator.clipboard.writeText(codes.join('\n')); $flux.toast({ text: copied, variant: 'success' })">{{ __('Copy') }}</flux:button>
                            <flux:button size="sm" icon="arrow-down-tray" as="a" :href="'data:text/plain;charset=utf-8,'.rawurlencode(implode(PHP_EOL, $this->codes))" download="aco-personal-recovery-codes.txt">{{ __('Download') }}</flux:button>
                        </div>
                    </div>

                    <flux:checkbox wire:model="saved" :label="__('I saved the codes somewhere safe')" data-test="onboarding-saved" />
                </x-aco.step>
                @break

            @case(App\Enums\OnboardingStep::Team)
                <x-aco.step
                    :name="$step->value"
                    icon="user-group"
                    :title="__('Your team')"
                    :description="__('Students, workouts and agenda live inside a team. Create yours, or join one you were invited to.')"
                    action="createTeam"
                    :label="__('Create team')"
                    :back="false"
                >
                    @if ($this->invitations->isNotEmpty())
                        <x-aco.rows data-test="onboarding-invitations">
                            @foreach ($this->invitations as $invitation)
                                <x-aco.row wire:key="invitation-{{ $invitation->code }}">
                                    {{ $invitation->team->name }}
                                    <x-slot:meta>{{ __(':inviter invited you to join this team.', ['inviter' => $invitation->inviter->name]) }}</x-slot:meta>
                                    <x-slot:trailing>
                                        <flux:button size="sm" variant="primary" wire:click="join('{{ $invitation->code }}')" data-test="onboarding-join">{{ __('Join') }}</flux:button>
                                    </x-slot:trailing>
                                </x-aco.row>
                            @endforeach
                        </x-aco.rows>
                        <flux:error name="invitation" />

                        <flux:separator :text="__('or create yours')" />
                    @endif

                    <flux:input wire:model="teamName" :label="__('Team name')" :placeholder="__('E.g. Strength Studio')" data-test="onboarding-team-name" />
                </x-aco.step>
                @break

            @case(App\Enums\OnboardingStep::Student)
                <x-aco.step
                    :name="$step->value"
                    icon="user-plus"
                    :title="__('Your first student')"
                    :description="__('Add one now to start building their workout, or leave it for later.')"
                    action="student"
                    :label="__('Add student')"
                    :back="false"
                    skip="skip"
                />
                @break
        @endswitch
    @endif

    <form method="POST" action="{{ route('logout') }}" class="text-center">
        @csrf
        <flux:button size="sm" variant="ghost" type="submit" data-test="onboarding-logout">{{ __('Wrong account? Log out') }}</flux:button>
    </form>

    @if (\Laravel\Fortify\Features::canManageTwoFactorAuthentication())
        <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="\Laravel\Fortify\Features::optionEnabled(\Laravel\Fortify\Features::twoFactorAuthentication(), 'confirm')" />
    @endif
</div>
