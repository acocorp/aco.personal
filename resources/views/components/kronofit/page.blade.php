{{--
    The frame of every page: an optional context line (breadcrumbs or a back link),
    the title with its actions on the right, a description or meta line, then the content.

    width: full (tools: lists, agenda, the workout builder), wide (profiles, the dashboard),
    form (forms and settings). Slots: context, leading (e.g. an avatar), badges (next to
    the title), actions, meta (replaces the description), and the content.
--}}
@props([
    'title' => null,
    'description' => null,
    'width' => 'full',
])

<div {{ $attributes->class([
    'mx-auto w-full',
    match ($width) {
        'form' => 'max-w-3xl',
        'wide' => 'max-w-6xl',
        default => 'max-w-[1440px]',
    },
]) }}>
    @if ($title !== null || isset($leading))
        <header class="mb-6 space-y-3">
            @isset($context)
                <div class="flex min-w-0 items-center gap-1.5 text-sm text-ink-subtle">{{ $context }}</div>
            @endisset

            <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                <div class="flex min-w-0 items-center gap-4">
                    @isset($leading)
                        {{ $leading }}
                    @endisset

                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                            <h1 class="text-xl font-semibold tracking-tight text-ink sm:text-[1.375rem]">{{ $title }}</h1>
                            @isset($badges)
                                {{ $badges }}
                            @endisset
                        </div>

                        @isset($meta)
                            <div class="mt-1 text-sm text-ink-muted">{{ $meta }}</div>
                        @elseif ($description)
                            <p class="mt-1 max-w-2xl text-sm text-ink-muted">{{ $description }}</p>
                        @endisset
                    </div>
                </div>

                @isset($actions)
                    <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
                @endisset
            </div>
        </header>
    @endif

    {{ $slot }}
</div>
