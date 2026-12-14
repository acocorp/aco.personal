@props(['title'])

<div role="group" aria-label="{{ $title }}" {{ $attributes->class('space-y-2.5 px-2.5 py-3') }}>
    <p class="eyebrow">{{ $title }}</p>
    {{ $slot }}
</div>
