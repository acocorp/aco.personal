{{--
    A surface: bordered, one step above the page. Optional header (title, description,
    actions) and footer. padding: false for content that brings its own (rows, tables).
--}}
@props([
    'title' => null,
    'description' => null,
    'padding' => true,
])

<div {{ $attributes->class('rounded-lg border border-line bg-surface') }}>
    @if ($title !== null || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line px-4 py-3">
            <div class="min-w-0">
                <h3 class="text-sm font-semibold text-ink">{{ $title }}</h3>
                @if ($description)
                    <p class="mt-0.5 text-xs text-ink-muted">{{ $description }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    <div @class(['p-4' => $padding])>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-4 py-2.5">{{ $footer }}</div>
    @endisset
</div>
