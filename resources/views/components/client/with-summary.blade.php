@props(['client', 'docked' => true])

<div @class(['grid w-full items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]' => $docked])>
    <div class="min-w-0">
        {{ $slot }}
    </div>

    <x-aco.side-panel name="client-summary" :label="__('Client details')" :docked="$docked" :class="$docked ? 'lg:-m-1 lg:p-1' : ''">
        <div wire:ignore.self @class(['p-4', 'lg:p-0' => $docked])>
            <livewire:pages::clients.summary :client="$client" :key="'summary-'.$client->ulid" />
        </div>
    </x-aco.side-panel>
</div>
