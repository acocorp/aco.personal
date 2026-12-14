@props([
    'title' => null,
    'description' => null,
    'padding' => true,
])

<div {{ $attributes->class('card') }}>
    @if ($title !== null || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line px-5 py-3.5">
            <div class="min-w-0">
                <h3 class="text-[15px] font-semibold text-ink">{{ $title }}</h3>
                @if ($description)
                    <p class="mt-0.5 text-xs text-ink-muted">{{ $description }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    <div @class(['p-5' => $padding])>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-5 py-3">{{ $footer }}</div>
    @endisset
</div>
