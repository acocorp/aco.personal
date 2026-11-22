{{--
    A vertical history, newest first. Items are aco.timeline-item.
    icons: the items carry icons (28px circles), so the line runs through their centre.
--}}
@props(['icons' => false])

<ol {{ $attributes->class([
    'relative before:absolute before:w-px before:bg-line',
    'space-y-5 before:inset-y-2 before:inset-s-[4.5px]' => ! $icons,
    'space-y-4 before:inset-y-3 before:inset-s-[13.5px]' => $icons,
]) }}>
    {{ $slot }}
</ol>
