@props(['handler', 'selected' => []])

@php
    $selected = array_values(array_intersect(array_filter((array) $selected, is_string(...)), array_keys(App\Services\BodyMap::areas())));
    $front = App\Services\BodyMap::areasOn('front');
    $back = App\Services\BodyMap::areasOn('back');
    $onlyBack = count(array_diff($selected, $front));
    $onlyFront = count(array_diff($selected, $back));
@endphp

<div
    aria-hidden="true"
    x-data="{ back: $el.dataset.startBack === '1' }"
    data-start-back="{{ $selected !== [] && $onlyBack === count($selected) ? '1' : '0' }}"
    style="{{ App\Services\BodyMap::style(['primary' => $selected, 'secondary' => []]) }}"
    {{ $attributes->class('flex flex-col items-center gap-2 select-none') }}
    data-test="body-map-picker"
>
    <flux:button size="sm" variant="ghost" icon="arrow-path" tabindex="-1" x-on:click="back = ! back" data-test="body-map-flip">
        <span x-show="! back">{{ __('Show back') }}</span>
        <span x-show="back" x-cloak>{{ __('Show front') }}</span>
        @foreach (['! back' => $onlyBack, 'back' => $onlyFront] as $side => $count)
            @if ($count)
                <span x-show="{{ $side }}" @if ($side === 'back') x-cloak @endif class="ms-1 rounded bg-ink px-1.5 text-2xs leading-4 text-canvas">{{ $count }}</span>
            @endif
        @endforeach
    </flux:button>

    <div class="min-h-0 w-full flex-1 perspective-distant">
        <div
            class="grid h-full transition-transform duration-700 ease-fluid transform-3d motion-reduce:transition-none [&_[data-region]]:cursor-pointer [&_[data-region]]:transition-[fill] [&_[data-region]]:duration-150 [&_[data-region]:hover]:[--bm-idle:var(--bm-hover)]"
            :class="back && 'rotate-y-180'"
            x-on:click="const area = $event.target.closest('[data-region]')?.dataset.region; if (area) $wire.call(@js($handler), area)"
        >
            <svg viewBox="0 0 660.46 1206.46" class="col-start-1 row-start-1 h-full w-auto max-w-full justify-self-center backface-hidden transition-[visibility] duration-0 delay-[90ms] motion-reduce:delay-0" :class="back && 'invisible'">{!! App\Services\BodyMap::markup('front') !!}</svg>
            <svg viewBox="0 0 660.46 1206.46" class="col-start-1 row-start-1 h-full w-auto max-w-full justify-self-center backface-hidden rotate-y-180 transition-[visibility] duration-0 delay-[90ms] motion-reduce:delay-0" :class="! back && 'invisible'">{!! App\Services\BodyMap::markup('back') !!}</svg>
        </div>
    </div>
</div>
