{{--
    Clickable body map: clicking an area calls $handler(area) on the Livewire
    component; the selected area is lit. A pointer shortcut only, so it is hidden
    from assistive tech: pair it with a select bound to the same value.
--}}
@props(['handler', 'selected' => ''])

<div
    aria-hidden="true"
    x-data
    x-on:click="const area = $event.target.closest('[data-region]')?.dataset.region; if (area) $wire.call(@js($handler), area)"
    {{-- Only known areas reach the style attribute: the value can come from the URL. --}}
    @if (array_key_exists((string) $selected, App\Services\BodyMap::areas())) style="--m-{{ $selected }}:var(--bm-primary)" @endif
    {{ $attributes->class('flex justify-center gap-[4%] select-none [&_[data-region]]:cursor-pointer [&_[data-region]]:transition-[fill] [&_[data-region]]:duration-150 [&_[data-region]:hover]:[--bm-idle:var(--bm-hover)]') }}
    data-test="body-map-picker"
>
    <svg viewBox="0 0 660.46 1206.46" class="h-full w-auto">{!! App\Services\BodyMap::markup('front') !!}</svg>
    <svg viewBox="0 0 660.46 1206.46" class="h-full w-auto">{!! App\Services\BodyMap::markup('back') !!}</svg>
</div>
