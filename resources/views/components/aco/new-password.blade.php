@props([
    'label',
    'description' => null,
    'username' => '',
])

<div
    x-data="acoNewPassword"
    x-modelable="value"
    {{ $attributes->whereStartsWith('wire:model') }}
    {{ $attributes->whereDoesntStartWith('wire:model')->class('space-y-3') }}
>
    <input x-ref="username" type="text" name="username" autocomplete="username" value="{{ $username }}" class="hidden" tabindex="-1" aria-hidden="true" readonly />

    <flux:input
        x-model="value"
        :name="$attributes->whereStartsWith('wire:model')->first()"
        type="password"
        viewable
        required
        autocomplete="new-password"
        :label="$label"
        :description="$description"
        data-test="new-password-input"
    />

    <flux:button size="sm" variant="subtle" icon="sparkles" x-on:click="suggest()" data-test="new-password-suggest">{{ __('Suggest a password') }}</flux:button>

    <div x-show="suggested !== '' && value === suggested" x-cloak class="space-y-2.5 rounded-lg border border-line bg-surface p-4" data-test="new-password-suggestion">
        <p class="text-sm font-medium text-ink">{{ __('Copy your password and keep it somewhere safe') }}</p>
        <flux:input x-bind:value="suggested" readonly copyable class="font-mono tracking-wide" :aria-label="__('Suggested password')" />
        <p class="text-xs text-ink-subtle">{{ __('It is how you sign in. If this device offers to save it, say yes.') }}</p>
    </div>
</div>
