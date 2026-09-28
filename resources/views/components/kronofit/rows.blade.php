{{--
    A list of kronofit.row items on one surface, divided by hairlines.
    flush: no border or background, for rows inside a panel or a drawer.
--}}
@props(['flush' => false])

<ul role="list" {{ $attributes->class([
    'divide-y divide-line',
    'overflow-hidden rounded-lg border border-line bg-surface' => ! $flush,
]) }}>
    {{ $slot }}
</ul>
