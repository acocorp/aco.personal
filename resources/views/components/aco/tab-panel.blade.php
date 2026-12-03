@props(['name', 'first' => false])

<div
    role="tabpanel"
    id="panel-{{ $name }}"
    aria-labelledby="tab-{{ $name }}"
    x-show="tab === @js((string) $name)"
    @unless ($first) x-cloak @endunless
    {{ $attributes->class('pt-6') }}
>
    {{ $slot }}
</div>
