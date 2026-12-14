<?php

use App\Actions\Programs\Create;
use App\Models\Program;
use App\Models\Client;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

new class extends Component {
    public Client $client;

    public string $name = '';

    public string $startsOn = '';

    public string $validity = 'days';

    public int $days = 30;

    public string $endsOn = '';

    public function mount(Client $client): void
    {
        Gate::authorize('update', $client);

        $this->client = $client;
        $this->startsOn = now()->toDateString();
        $this->endsOn = now()->addDays(29)->toDateString();
    }

    public function save(Create $createProgram): void
    {
        Gate::authorize('update', $this->client);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'startsOn' => ['required', 'date'],
            'validity' => ['required', 'in:days,date'],
            'days' => ['required_if:validity,days', 'integer', 'min:1', 'max:365'],
            'endsOn' => ['required_if:validity,date', 'nullable', 'date', 'after_or_equal:startsOn'],
        ]);

        $program = $createProgram->handle($this->client, $validated, Auth::user());

        Flux::toast(variant: 'success', text: __('Phase created. Now add its workouts.'));

        $this->redirectRoute('programs.show', ['client' => $this->client, 'program' => $program], navigate: true);
    }

    public function render()
    {
        return $this->view()->title(__('New program for :name', ['name' => $this->client->name]));
    }
}; ?>

<x-aco.page width="form" :title="__('New program')" :description="__('For :name. You add its workouts, and the day of each one, right after.', ['name' => $client->name])">
    <x-slot:context>
        <flux:link :href="route('clients.index')" wire:navigate variant="subtle" class="shrink-0 text-sm">{{ __('Clients') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('clients.show', $client)" wire:navigate variant="subtle" class="min-w-0 truncate text-sm">{{ $client->name }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5 shrink-0" />
        <flux:link :href="route('clients.show', $client).'#fases'" wire:navigate variant="subtle" class="shrink-0 text-sm" data-test="crumb-phases">{{ __('Phases') }}</flux:link>
    </x-slot:context>

    <form wire:submit="save">
        <x-aco.form-section :title="__('Phase')" :description="__('A period of training with its own goal.')">
            <flux:input wire:model="name" :label="__('Name')" :placeholder="__('e.g., Hypertrophy, Adaptation, Return from injury')" required autofocus data-test="program-name" />
            <x-aco.date-input wire:model="startsOn" :label="__('Starts on')" required class="max-w-48" />
        </x-aco.form-section>

        <x-aco.form-section :title="__('Valid')" :description="__('When it ends, the agenda and the dashboard remind you to renew it.')">
            <x-aco.segmented
                wire:model.live="validity"
                size="base"
                :label="__('Valid')"
                :options="['days' => __('For a number of days'), 'date' => __('Until a date')]"
            />

            @if ($validity === 'days')
                <flux:field>
                    <flux:label>{{ __('Days') }}</flux:label>
                    <x-aco.stepper wire:model="days" :label="__('Days')" :min="1" :max="365" />
                    <flux:error name="days" />
                </flux:field>
            @else
                <x-aco.date-input wire:model="endsOn" :label="__('Ends on')" required class="max-w-48" />
            @endif
        </x-aco.form-section>

        <x-aco.form-actions divided>
            <flux:button variant="ghost" :href="route('clients.show', $client)" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="program-save">{{ __('Create program') }}</flux:button>
        </x-aco.form-actions>
    </form>
</x-aco.page>
