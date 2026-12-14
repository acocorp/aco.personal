<?php

use App\Actions\Clients\Update;
use App\Concerns\ClientValidationRules;
use App\Enums\ClientGoal;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Livewire\Forms;
use App\Models\Client;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use InteractsWithTrainers, ClientValidationRules;

    public Client $client;

    public Forms\Client $form;

    public ?int $responsibleId = null;

    public string $status = '';

    public function mount(Client $client): void
    {
        Gate::authorize('update', $client);

        $this->client = $client;
        $this->form->name = $client->name;
        $this->form->phone = (string) $client->phone;
        $this->form->whatsapp = $client->whatsapp;
        $this->form->email = (string) $client->email;
        $this->form->birthDate = (string) $client->birth_date?->toDateString();
        $this->form->goal = (string) $client->goal;
        $this->form->goals = $client->goals->map(fn (ClientGoal $goal) => $goal->value)->values()->all();
        $this->responsibleId = $client->responsible_id;
        $this->status = $client->status->value;
    }

    #[Computed]
    public function choosesResponsible(): bool
    {
        return $this->managesClients && ($this->trainers->count() > 1 || $this->client->responsible_id === null);
    }

    protected function rules(): array
    {
        return [
            'responsibleId' => $this->responsibleRules($this->client->team_id),
            'status' => $this->clientStatusRules(),
        ];
    }

    public function save(Update $updateClient): void
    {
        Gate::authorize('update', $this->client);

        $validated = $this->validate();

        $updateClient->handle(Auth::user(), $this->client, $validated);

        Flux::toast(variant: 'success', text: __('Client updated.'));

        $this->redirectRoute('clients.show', $this->client, navigate: true);
    }

    public function delete(): void
    {
        Gate::authorize('delete', $this->client);

        $this->client->delete();

        Flux::toast(variant: 'success', text: __('Client removed.'));

        $this->redirectRoute('clients.index', navigate: true);
    }

    public function render()
    {
        return $this->view()->title(__('Edit :name', ['name' => $this->client->name]));
    }
}; ?>

<x-aco.page width="form" :title="__('Edit :name', ['name' => $client->name])">
    <x-slot:context>
        <flux:link :href="route('clients.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Clients') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <flux:link :href="route('clients.show', $client)" wire:navigate variant="subtle" class="truncate text-sm">{{ $client->name }}</flux:link>
    </x-slot:context>

    <form wire:submit="save">
        @include('pages.clients.form-fields', ['withStatus' => true])

        <x-aco.form-actions divided>
            <flux:button variant="ghost" :href="route('clients.show', $client)" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="client-save">{{ __('Save changes') }}</flux:button>
        </x-aco.form-actions>
    </form>

    <x-aco.form-section :title="__('Remove client')" :description="__('The client disappears from your lists. Their history is kept.')" class="mt-10">
        <div>
            <flux:button
                variant="danger"
                size="sm"
                wire:click="delete"
                wire:aco-confirm="{{ __('Remove :name?', ['name' => $client->name]) }}"
                data-confirm-body="{{ __('The client disappears from your lists. Their history is kept.') }}"
                data-confirm-label="{{ __('Remove') }}"
                data-test="client-delete"
            >{{ __('Remove') }}</flux:button>
        </div>
    </x-aco.form-section>
</x-aco.page>
