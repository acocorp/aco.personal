{{--
    Front and back of the body with the exercise's muscles lit: main ones solid,
    auxiliary ones lighter, or the given regions. With a workout's activation
    (WorkoutActivation), its shades instead: the small version of workout.activation-map.
    Size it with a height class; the width follows.
    The drawing is one cached file (public/images/body-map.svg) shared through
    <use>, so a list of exercises does not repeat the paths.
--}}
@props(['exercise' => null, 'regions' => null, 'activation' => null])

@php
    $style = $activation?->style() ?? App\Services\BodyMap::style($regions ?? App\Services\BodyMap::regions($exercise->primaryMuscles ?? [], $exercise->auxMuscles ?? []));
    $sprite = App\Services\BodyMap::spriteUrl();
@endphp

<span aria-hidden="true" style="{{ $style }}" {{ $attributes->class('inline-flex shrink-0 gap-[4%]') }} data-test="body-map">
    <svg viewBox="0 0 660.46 1206.46" class="h-full w-auto"><use href="{{ $sprite }}#front" /></svg>
    <svg viewBox="0 0 660.46 1206.46" class="h-full w-auto"><use href="{{ $sprite }}#back" /></svg>
</span>
