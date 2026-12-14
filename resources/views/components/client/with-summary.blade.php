@props(['client', 'program' => null, 'docked' => true])

<div @class(['grid w-full items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]' => $docked])>
    <div class="min-w-0">
        {{ $slot }}
    </div>

    <x-aco.side-panel name="client-summary" :label="__('Client details')" :docked="$docked" :class="$docked ? 'lg:rounded-lg lg:border lg:border-line lg:bg-surface' : ''">
        <div wire:ignore.self class="px-4 pt-2 pb-3">
            <div @class(['eyebrow pt-2 pb-2', 'max-lg:hidden' => $docked, 'hidden' => ! $docked])>{{ __('Client details') }}</div>
            <livewire:pages::clients.summary :client="$client" :program="$program" :key="'summary-'.$client->ulid" />
        </div>
    </x-aco.side-panel>
</div>
