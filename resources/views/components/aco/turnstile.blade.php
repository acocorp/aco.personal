@php
    $model = $attributes->whereStartsWith('wire:model')->first();
@endphp

<div class="space-y-2">
    <div
        x-data="acoTurnstile('{{ config('services.turnstile.site_key') }}')"
        x-modelable="token"
        {{ $attributes->whereStartsWith('wire:model') }}
        data-test="turnstile"
    >
        <div x-ref="box" wire:ignore></div>
    </div>

    <flux:error :name="$model ?? \App\Rules\Turnstile::FIELD" />
</div>
