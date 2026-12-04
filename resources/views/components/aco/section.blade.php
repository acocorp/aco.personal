@props([
    'title' => null,
    'description' => null,
    'count' => null,
])

<section {{ $attributes->class('min-w-0 space-y-3.5') }}>
    @if ($title !== null || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <div class="min-w-0">
                <h2 class="headline text-[1.375rem] leading-7 text-ink">
                    {{ $title }}@if ($count !== null)<span class="ms-1.5 font-semibold tabular-nums text-ink-subtle">{{ $count }}</span>@endif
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
