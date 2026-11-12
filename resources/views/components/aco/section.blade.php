{{--
    A titled block inside a page: title (with an optional count), description and
    actions on one line, the content below. No border of its own; put a panel or
    rows inside when the content needs a surface.
--}}
@props([
    'title' => null,
    'description' => null,
    'count' => null,
])

<section {{ $attributes->class('min-w-0 space-y-3') }}>
    @if ($title !== null || isset($actions))
        <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-2">
            <div class="min-w-0">
                <h2 class="text-sm font-semibold text-ink">
                    {{ $title }}@if ($count !== null)<span class="ms-1.5 font-normal tabular-nums text-ink-subtle">{{ $count }}</span>@endif
                </h2>
                @if ($description)
                    <p class="mt-0.5 text-sm text-ink-muted">{{ $description }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    {{ $slot }}
</section>
