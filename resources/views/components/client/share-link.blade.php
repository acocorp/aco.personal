@props([
    'client',
    'link',
    'size' => 'xs',
    'variant' => 'ghost',
])

@php
    $firstName = Str::before($client->name, ' ') ?: $client->name;
    $message = $client->hasAccess()
        ? __('Hi, :name! Create a new password on this link: :url', ['name' => $firstName, 'url' => $link])
        : __('Hi, :name! Finish your sign-up and create your password on this link: :url', ['name' => $firstName, 'url' => $link]);
@endphp

<div {{ $attributes->class('space-y-2') }} data-test="client-share">
    <flux:input :value="$link" :aria-label="__('Access link')" readonly copyable data-test="client-access-url" />

    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="flex items-center gap-1.5 text-xs text-ink-subtle">
            <flux:icon.clock variant="micro" class="size-3.5 shrink-0" />
            {{ __('Opens once, for 7 days. A new link cancels this one.') }}
        </p>

        <div class="flex flex-wrap items-center gap-2">
            @if ($whatsapp = $client->whatsappUrl())
                <flux:button
                    :size="$size"
                    :variant="$variant"
                    icon="chat-bubble-left-ellipsis"
                    :href="$whatsapp.'?text='.rawurlencode($message)"
                    target="_blank"
                    rel="noopener"
                    data-test="client-access-whatsapp"
                >{{ __('Send on WhatsApp') }}</flux:button>
            @endif
            @if ($client->email)
                <flux:button
                    :size="$size"
                    :variant="$variant"
                    icon="envelope"
                    :href="'mailto:'.$client->email.'?subject='.rawurlencode(__('Your link to :app', ['app' => config('app.name', 'aço.personal')])).'&body='.rawurlencode($message)"
                    data-test="client-access-email"
                >{{ __('Send by e-mail') }}</flux:button>
            @endif
        </div>
    </div>
</div>
