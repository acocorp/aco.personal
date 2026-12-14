<?php

use App\Actions\Clients\AccessLink;
use App\Actions\Clients\RevokeAccess;
use App\Enums\ClientStatus;
use App\Models\Client;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public Client $client;

    #[Locked]
    public ?string $link = null;

    public function mount(Client $client): void
    {
        Gate::authorize('view', $client);

        $this->client = $client;
    }

    public function createLink(AccessLink $createLink): void
    {
        Gate::authorize('update', $this->client);
        abort_unless($this->client->status === ClientStatus::Active, 403);

        $this->link = $createLink->handle($this->client);
    }

    public function revoke(RevokeAccess $revoke): void
    {
        Gate::authorize('update', $this->client);

        $revoke->handle($this->client);
        $this->client->refresh();
        $this->link = null;

        Flux::toast(variant: 'success', text: __('Access ended. The client no longer signs in.'));
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $client);
    $active = $client->status === ClientStatus::Active;
    $firstName = Str::before($client->name, ' ') ?: $client->name;
    $area = preg_replace('#^https?://#', '', route('client.home'));
@endphp

<x-aco.section :title="__('Client access')" :description="__('Their phase, workouts and agenda, at :url.', ['url' => $area])" data-test="client-access">
    @if ($canEdit && $active)
        <x-slot:actions>
            <flux:button size="sm" icon="link" wire:click="createLink" data-test="client-access-link">{{ __('Client link') }}</flux:button>
        </x-slot:actions>
    @endif

    <div class="space-y-3 card p-4 text-sm">
        @if (! $active)
            <p class="text-ink-muted" data-test="client-access-inactive">{{ __('Inactive clients do not sign in.') }}</p>
        @elseif ($client->hasAccess())
            <p class="flex items-start gap-2 text-ink" data-test="client-access-on">
                <flux:icon.check-circle variant="micro" class="mt-0.5 size-4 shrink-0 text-success" />
                <span>{{ __('Signs in with :login and the password they created.', ['login' => $client->phone ?: $client->email]) }}</span>
            </p>
            <p class="text-ink-subtle">
                {{ $client->last_login_at ? __('Last access :when.', ['when' => $client->last_login_at->diffForHumans()]) : __('Has not signed in yet.') }}
            </p>
        @else
            <p class="text-ink-muted" data-test="client-access-off">{{ __('Sign-up pending. Send the link: :name checks their details, authorizes the health information and creates a password.', ['name' => $firstName]) }}</p>
        @endif

        @if ($link)
            <x-client.share-link :client="$client" :link="$link" class="border-t border-line pt-3" />
        @endif

        @if ($canEdit && $client->hasAccess())
            <div class="border-t border-line pt-3">
                <flux:button
                    size="xs"
                    variant="ghost"
                    wire:click="revoke"
                    wire:aco-confirm="{{ __('End the access of :name?', ['name' => $client->name]) }}"
                    data-confirm-body="{{ __('Their password stops working on every device. A new access link brings it back.') }}"
                    data-confirm-label="{{ __('End access') }}"
                    data-test="client-access-revoke"
                >{{ __('End access') }}</flux:button>
            </div>
        @endif
    </div>
</x-aco.section>
