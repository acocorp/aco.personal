@props([
    'title' => null,
    'description' => null,
    'width' => 'full',
    'hero' => false,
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
        @isset($context)
            <div class="mb-3 flex min-w-0 items-center gap-1.5 text-sm text-ink-subtle">{{ $context }}</div>
        @endisset

        <header @class(['mb-8' => ! $hero, 'dark card mb-6 overflow-hidden' => $hero])>
            <div @class(['flex flex-wrap items-start justify-between gap-x-6 gap-y-4', 'p-5 sm:p-6' => $hero])>
                <div class="flex min-w-0 items-center gap-5">
                    @isset($leading)
                        {{ $leading }}
                    @endisset

                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h1 @class([
                                'font-display font-bold tracking-[0.005em] text-ink',
                                'text-[2rem] leading-9 sm:text-[2.5rem] sm:leading-[2.75rem]' => ! $hero,
                                'text-[2.25rem] leading-10 sm:text-[2.75rem] sm:leading-[3rem]' => $hero,
                            ])>{{ $title }}</h1>
                            @isset($badges)
                                {{ $badges }}
                            @endisset
                        </div>

                        @isset($meta)
                            <div class="mt-1 text-[15px] text-ink-muted">{{ $meta }}</div>
                        @elseif ($description)
                            <p class="mt-1 max-w-2xl text-[15px] text-ink-muted">{{ $description }}</p>
                        @endisset
                    </div>
                </div>

                @isset($actions)
                    <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
                @endisset
            </div>

            @isset($stats)
                <div class="grid grid-cols-2 border-t border-line lg:grid-cols-4 [&>*]:border-line max-lg:[&>*:nth-child(-n+2)]:border-b max-lg:[&>*:nth-child(odd)]:border-e lg:[&>*:not(:last-child)]:border-e">
                    {{ $stats }}
                </div>
            @endisset
        </header>
    @endif

    {{ $slot }}
</div>
