<?php

use App\Actions\Clients\SignIn;
use App\Enums\ClientStatus;
use App\Models\Scopes\TeamScope;
use App\Models\Client;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public function mount(): void
    {
        if ($this->profiles->isEmpty()) {
            $this->redirectRoute('client.login');
        }
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function profiles(): Collection
    {
        return Client::query()
            ->withoutGlobalScope(TeamScope::class)
            ->whereIn('id', session(SignIn::PROFILES, []))
            ->where('status', ClientStatus::Active)
            ->whereNotNull('password')
            ->whereHas('team')
            ->with('responsible:id,name')
            ->orderBy('name')
            ->get();
    }

    public function choose(int $id, SignIn $signIn): void
    {
        $client = $this->profiles->firstWhere('id', $id);
        abort_if($client === null, 404);

        $signIn->handle($client, $this->profiles->pluck('id')->all());

        $this->redirectRoute('client.home');
    }

    public function render()
    {
        return $this->view()->layout('layouts::client')->title(__('Choose a profile'));
    }
}; ?>

<div class="space-y-6">
    <header class="space-y-1.5">
        <h1 class="text-xl font-semibold text-ink sm:text-[1.375rem]">{{ __('Whose workouts?') }}</h1>
        <p class="text-sm text-ink-muted">{{ __('This WhatsApp and password open more than one profile.') }}</p>
    </header>

    <x-aco.rows data-test="client-profiles">
        @foreach ($this->profiles as $profile)
            <x-aco.row :action="'choose('.$profile->id.')'" wire:key="profile-{{ $profile->id }}" data-test="client-profile">
                <x-slot:leading>
                    <flux:avatar :name="$profile->name" size="sm" />
                </x-slot:leading>
                {{ $profile->name }}
                @if ($profile->responsible)
                    <x-slot:meta>{{ __('with :trainer', ['trainer' => $profile->responsible->name]) }}</x-slot:meta>
                @endif
                <x-slot:trailing><flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" /></x-slot:trailing>
            </x-aco.row>
        @endforeach
    </x-aco.rows>
</div>
