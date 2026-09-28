{{--
    Frame of the settings pages: the sections of the account on the left (a strip
    on phones), the current one on the right.
--}}
@props([
    'heading' => null,
    'subheading' => null,
])

@php
    $sections = [
        ['profile.edit', 'profile.edit', 'user-circle', __('Profile')],
        ['security.edit', 'security.edit', 'shield-check', __('Security')],
        ['teams.index', 'teams.*', 'user-group', __('Teams')],
        ['appearance.edit', 'appearance.edit', 'swatch', __('Appearance')],
    ];
@endphp

<x-kronofit.page width="wide" :title="__('Settings')" :description="__('Manage your profile and account settings')" {{ $attributes }}>
    <div class="grid items-start gap-6 md:grid-cols-[12rem_minmax(0,1fr)] md:gap-10">
        <nav aria-label="{{ __('Settings') }}" class="-mx-4 flex gap-1 overflow-x-auto border-b border-line px-4 scrollbar-none md:sticky md:top-6 md:mx-0 md:flex-col md:border-0 md:px-0">
            @foreach ($sections as [$route, $match, $icon, $label])
                @php
                    $current = request()->routeIs($match);
                @endphp
                <a
                    href="{{ route($route) }}"
                    wire:navigate
                    @if ($current) aria-current="page" @endif
                    @class([
                        'relative flex h-9 shrink-0 items-center gap-2 rounded-md px-2.5 text-sm font-medium whitespace-nowrap transition-colors duration-150 ease-fluid focus-ring',
                        'text-ink md:bg-selected' => $current,
                        'text-ink-muted hover:bg-hover hover:text-ink' => ! $current,
                    ])
                >
                    <flux:icon :icon="$icon" variant="outline" class="size-4 max-md:hidden" />
                    {{ $label }}
                    @if ($current)
                        <span aria-hidden="true" class="absolute inset-x-2 -bottom-px h-0.5 rounded-full bg-ink md:hidden"></span>
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="min-w-0 max-w-2xl space-y-6">
            @if ($heading)
                <div>
                    <h2 class="text-base font-semibold text-ink">{{ $heading }}</h2>
                    @if ($subheading)
                        <p class="mt-0.5 text-sm text-ink-muted">{{ $subheading }}</p>
                    @endif
                </div>
            @endif

            {{ $slot }}
        </div>
    </div>
</x-kronofit.page>
