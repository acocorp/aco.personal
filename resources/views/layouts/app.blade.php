{{--
    The app shell. Desktop: sidebar with the navigation grouped by what the personal
    does. Tablet (md to lg): the same sidebar as an icon rail. Phone: a top bar and a
    bottom tab bar with the daily destinations; the rest is under "More".
--}}
@php
    $user = auth()->user();
    // The agenda flags phases to renew on top; the menu counts them.
    $phasesToRenew = app(App\Actions\Agenda\FindPhasesToRenew::class)->count($user);
    $canManageProfiles = $user->can('create', App\Models\ProfileTemplate::class);
    // Your open tasks, on the Tasks item.
    $myTasks = App\Models\Task::query()->open()->where('assignee_id', $user->id)->count();

    $navigation = [
        __('Day to day') => [
            ['route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'home', 'label' => __('Dashboard'), 'short' => __('Home'), 'test' => 'nav-dashboard'],
            ['route' => 'agenda.index', 'match' => 'agenda.*', 'icon' => 'calendar-days', 'label' => __('Agenda'), 'badge' => $phasesToRenew ?: null, 'test' => 'nav-agenda'],
            ['route' => 'tasks.index', 'match' => 'tasks.*', 'icon' => 'check-circle', 'label' => __('Tasks'), 'badge' => $myTasks ?: null, 'test' => 'nav-tasks'],
            ['route' => 'students.index', 'match' => ['students.*', 'programs.*', 'workouts.*', 'sessions.*'], 'icon' => 'users', 'label' => __('Students'), 'test' => 'nav-students'],
        ],
        __('Training') => [
            ['route' => 'exercises.index', 'match' => 'exercises.*', 'icon' => 'bolt', 'label' => __('Exercises'), 'test' => 'nav-exercises'],
            ['route' => 'templates.index', 'match' => 'templates.*', 'icon' => 'rectangle-stack', 'label' => __('Schedules'), 'test' => 'nav-templates'],
        ],
        __('Management') => array_values(array_filter([
            $canManageProfiles ? ['route' => 'profiles.index', 'match' => 'profiles.*', 'icon' => 'tag', 'label' => __('Profiles'), 'test' => 'nav-profiles'] : null,
            ['route' => 'teams.edit', 'match' => 'teams.*', 'icon' => 'user-group', 'label' => __('Team'), 'test' => 'nav-team'],
            ['route' => 'profile.edit', 'match' => ['profile.edit', 'security.edit', 'appearance.edit'], 'icon' => 'cog-6-tooth', 'label' => __('Settings'), 'test' => 'nav-settings'],
        ])),
    ];

    $tabs = ['dashboard', 'agenda.index', 'students.index', 'exercises.index'];
    $items = collect($navigation)->flatten(1)->keyBy('route');
    $inMore = $items->except($tabs)->contains(fn (array $item) => request()->routeIs($item['match']));
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh">
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:inset-s-3 focus:top-3 focus:z-60 focus:rounded-md focus:bg-ink focus:px-3 focus:py-2 focus:text-sm focus:text-canvas">{{ __('Skip to content') }}</a>

        <div class="md:grid md:grid-cols-[4.25rem_minmax(0,1fr)] lg:grid-cols-[15rem_minmax(0,1fr)]">
            <aside class="sticky top-0 hidden h-dvh flex-col gap-4 border-e border-line px-3 py-4 md:flex md:max-lg:px-2" aria-label="{{ __('Main navigation') }}">
                <div class="flex items-center px-1 md:max-lg:justify-center md:max-lg:px-0">
                    <x-kronofit.brand :href="route('dashboard')" class="lg:hidden" compact />
                    <x-kronofit.brand :href="route('dashboard')" class="max-lg:hidden" />
                </div>

                <livewire:team-switcher />

                <nav class="flex-1 space-y-5 overflow-y-auto" aria-label="{{ __('Main navigation') }}">
                    @foreach ($navigation as $group => $groupItems)
                        <div class="space-y-0.5">
                            <div class="eyebrow px-2 pb-1 md:max-lg:sr-only">{{ $group }}</div>
                            @foreach ($groupItems as $item)
                                <x-kronofit.nav-item
                                    :href="route($item['route'])"
                                    :icon="$item['icon']"
                                    :current="request()->routeIs($item['match'])"
                                    :badge="$item['badge'] ?? null"
                                    :data-test="$item['test']"
                                >{{ $item['label'] }}</x-kronofit.nav-item>
                            @endforeach
                        </div>
                    @endforeach
                </nav>

                <div class="border-t border-line pt-3">
                    <x-kronofit.user-menu class="lg:hidden" compact />
                    <x-kronofit.user-menu class="max-lg:hidden" />
                </div>
            </aside>

            <div class="min-w-0">
                <header class="sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b border-line bg-canvas px-4 md:hidden">
                    <x-kronofit.brand :href="route('dashboard')" />
                    <x-kronofit.user-menu compact position="bottom" />
                </header>

                <main id="main" class="px-4 pt-5 pb-28 sm:px-6 md:pb-12 lg:px-8 lg:pt-7">
                    {{ $slot }}
                </main>
            </div>
        </div>

        <nav class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t border-line bg-canvas pb-[env(safe-area-inset-bottom)] md:hidden" aria-label="{{ __('Main navigation') }}">
            @foreach ($tabs as $route)
                @php $item = $items[$route]; @endphp
                @php $current = request()->routeIs($item['match']); @endphp
                <a
                    href="{{ route($route) }}"
                    wire:navigate
                    @if ($current) aria-current="page" @endif
                    @class(['relative flex h-16 flex-col items-center justify-center gap-1 text-2xs font-medium focus-ring', 'text-ink' => $current, 'text-ink-subtle' => ! $current])
                >
                    @if ($current)
                        <span aria-hidden="true" class="absolute inset-x-5 top-0 h-0.5 rounded-full bg-ink"></span>
                    @endif
                    <span class="relative">
                        <flux:icon :icon="$item['icon']" :variant="$current ? 'solid' : 'outline'" class="size-5" />
                        @if (! empty($item['badge']))
                            <span aria-hidden="true" class="absolute -top-0.5 -inset-e-1 size-2 rounded-full bg-amber-500 ring-2 ring-canvas"></span>
                        @endif
                    </span>
                    {{ $item['short'] ?? $item['label'] }}
                </a>
            @endforeach

            <flux:modal.trigger name="mobile-more">
                <button type="button" @class(['relative flex h-16 flex-col items-center justify-center gap-1 text-2xs font-medium focus-ring', 'text-ink' => $inMore, 'text-ink-subtle' => ! $inMore])>
                    @if ($inMore)
                        <span aria-hidden="true" class="absolute inset-x-5 top-0 h-0.5 rounded-full bg-ink"></span>
                    @endif
                    <flux:icon.ellipsis-horizontal-circle class="size-5" />
                    {{ __('More') }}
                </button>
            </flux:modal.trigger>
        </nav>

        <x-kronofit.drawer name="mobile-more" position="bottom" :title="__('More')" class="md:hidden">
            <div class="space-y-5">
                <livewire:team-switcher />

                @foreach ($navigation as $group => $groupItems)
                    <div class="space-y-0.5">
                        <div class="eyebrow px-2 pb-1">{{ $group }}</div>
                        @foreach ($groupItems as $item)
                            <x-kronofit.nav-item :href="route($item['route'])" :icon="$item['icon']" :current="request()->routeIs($item['match'])" :badge="$item['badge'] ?? null">{{ $item['label'] }}</x-kronofit.nav-item>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </x-kronofit.drawer>

        <livewire:create-team-modal />
        <livewire:exercise-preview />
        <livewire:add-to-workout />
        <x-kronofit.confirm-dialog />

        @persist('toast')
            <flux:toast.group position="bottom end" class="max-md:mb-16">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
