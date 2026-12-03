@props(['exercise' => null, 'regions' => null, 'activation' => null])

@php
    $style = $activation?->style() ?? App\Services\BodyMap::style($regions ?? App\Services\BodyMap::regions($exercise->primaryMuscles ?? [], $exercise->auxMuscles ?? []));
    $sprite = App\Services\BodyMap::spriteUrl();
@endphp

<span aria-hidden="true" style="{{ $style }}" {{ $attributes->class('inline-flex shrink-0 gap-[4%]') }} data-test="body-map">
    <svg viewBox="0 0 660.46 1206.46" class="h-full w-auto"><use href="{{ $sprite }}#front" /></svg>
    <svg viewBox="0 0 660.46 1206.46" class="h-full w-auto"><use href="{{ $sprite }}#back" /></svg>
</span>
