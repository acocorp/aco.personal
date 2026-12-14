@props([
    'name',
    'model',
    'src' => null,
    'initials' => null,
    'remove' => null,
])

<div
    x-data="acoAvatarInput(@js($model), @js(__('This image could not be read. Use a JPG, PNG or WebP.')))"
    {{ $attributes->class('flex items-center gap-4') }}
>
    <flux:avatar :name="$name" :initials="$initials" :src="$src" size="xl" circle class="shrink-0" />

    <div class="min-w-0 space-y-2">
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" icon="camera" x-on:click="$refs.file.click()" x-bind:disabled="busy" data-test="avatar-change">{{ __('Change photo') }}</flux:button>

            @if ($src && $remove)
                <flux:button size="sm" variant="ghost" wire:click="{{ $remove }}" data-test="avatar-remove">{{ __('Remove') }}</flux:button>
            @endif
        </div>

        <input type="file" accept="image/*" class="sr-only" tabindex="-1" x-ref="file" x-on:change="pick($event)" />

        <p class="text-xs text-ink-subtle" x-show="!busy && !error">{{ __('JPG, PNG or WebP. It is cropped square.') }}</p>
        <p class="text-xs text-ink-subtle" x-show="busy" x-cloak>{{ __('Sending…') }}</p>
        <p class="text-xs text-danger" x-show="error" x-text="error" x-cloak></p>
        <flux:error :name="$model" />
    </div>
</div>
