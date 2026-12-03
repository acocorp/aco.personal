@props(['flush' => false])

<ul role="list" {{ $attributes->class([
    'divide-y divide-line',
    'overflow-hidden rounded-lg border border-line bg-surface' => ! $flush,
]) }}>
    {{ $slot }}
</ul>
