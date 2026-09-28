{{-- Facts on one line, "a · b · c", skipping the empty ones. --}}
@props(['items' => []])

@php($items = array_values(array_filter($items, fn ($item) => filled($item))))

<span {{ $attributes->class('inline') }}>
    @foreach ($items as $item)
        @if (! $loop->first)<span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>@endif<span>{{ $item }}</span>
    @endforeach
</span>
