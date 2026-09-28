<?php

use Livewire\Component;
use Livewire\Attributes\Title;

new #[Title('Appearance settings')] class extends Component {
    //
}; ?>

<x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">
    <x-kronofit.panel :title="__('Theme')" :description="__('KronoFit is made to be used dark; light and your system setting work too.')">
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance" :aria-label="__('Theme')">
            <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
            <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
            <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
        </flux:radio.group>
    </x-kronofit.panel>
</x-pages::settings.layout>
