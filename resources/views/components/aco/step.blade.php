@props([
    'name',
    'title',
    'description' => null,
    'icon' => null,
    'action' => 'next',
    'label' => null,
    'back' => true,
    'cancel' => null,
    'skip' => null,
])

<form
    wire:key="step-{{ $name }}"
    wire:submit="{{ $action }}"
    {{ $attributes->class('transition-[opacity,translate] duration-300 ease-fluid starting:translate-y-1 starting:opacity-0 motion-reduce:transition-none') }}
    data-test="step-{{ $name }}"
>
    <div class="space-y-6">
        <header class="space-y-1.5">
            @if ($icon)
                <span class="mb-4 grid size-12 place-items-center rounded-full bg-selected text-ink">
                    <flux:icon :icon="$icon" />
                </span>
            @endif
            <h2 class="headline text-[1.75rem] leading-8 text-ink">{{ $title }}</h2>
            @if ($description)
                <p class="text-sm text-ink-muted">{{ $description }}</p>
            @endif
        </header>

        {{ $slot }}
    </div>

    <x-aco.form-actions>
        @if ($back)
            <flux:button variant="ghost" icon="arrow-left" wire:click="back" class="me-auto" data-test="step-back">{{ __('Back') }}</flux:button>
        @elseif ($cancel)
            <flux:button variant="ghost" :href="$cancel" wire:navigate class="me-auto" data-test="step-cancel">{{ __('Cancel') }}</flux:button>
        @elseif ($skip)
            <flux:button variant="ghost" wire:click="{{ $skip }}" class="me-auto" data-test="step-skip">{{ __('Not now') }}</flux:button>
        @endif

        @if ($label)
            <flux:button variant="primary" type="submit" class="max-sm:grow" data-test="step-send">{{ $label }}</flux:button>
        @else
            <flux:button variant="primary" type="submit" icon-trailing="arrow-right" class="max-sm:grow" data-test="step-next">{{ __('Continue') }}</flux:button>
        @endif
    </x-aco.form-actions>
</form>
