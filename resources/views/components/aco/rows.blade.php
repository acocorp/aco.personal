@props(['flush' => false])

<ul role="list" {{ $attributes->class([
    'divide-y divide-line',
    'overflow-hidden card' => ! $flush,
]) }}>
    {{ $slot }}
</ul>
