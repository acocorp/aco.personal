@php
    $user = auth()->user();
    $phasesToRenew = app(App\Actions\Agenda\FindPhasesToRenew::class)->count($user);
    $canManageProfiles = $user->can('create', App\Models\ProfileTemplate::class);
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
            ['route' => 'teams.show', 'match' => 'teams.show', 'icon' => 'user-group', 'label' => __('Team'), 'test' => 'nav-team'],
            ['route' => 'profile.edit', 'match' => ['profile.edit', 'security.edit'], 'icon' => 'cog-6-tooth', 'label' => __('Settings'), 'test' => 'nav-settings'],
        ])),
    ];

    $items = collect($navigation)->flatten(1)->keyBy('route');
    $account = ['teams.show', 'profile.edit'];
    $tabs = ['dashboard', 'agenda.index', 'students.index', 'exercises.index'];
    $inMore = $items->except($tabs)->contains(fn (array $item) => request()->routeIs($item['match']));
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh">
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:inset-s-3 focus:top-3 focus:z-60 focus:rounded-full focus:bg-ink focus:px-4 focus:py-2 focus:text-sm focus:text-surface">{{ __('Skip to content') }}</a>

        <header class="sticky top-0 z-30 border-b border-line bg-canvas/85 backdrop-blur-md">
            <div class="mx-auto flex min-h-16 max-w-[1440px] flex-wrap items-center gap-x-6 px-4 sm:px-6 lg:px-8">
                <x-aco.brand :href="route('dashboard')" />

                <nav class="order-last -mx-1 flex w-full gap-0.5 overflow-x-auto px-1 pb-3 scrollbar-none max-md:hidden xl:order-none xl:w-auto xl:flex-1 xl:pb-0" aria-label="{{ __('Main navigation') }}">
                    @foreach ($items->except($account) as $item)
                        <x-aco.nav-item
                            :href="route($item['route'])"
                            :current="request()->routeIs($item['match'])"
                            :badge="$item['badge'] ?? null"
                            :data-test="$item['test']"
                        >{{ $item['label'] }}</x-aco.nav-item>
                    @endforeach
                </nav>

                <div class="ms-auto flex items-center gap-2">
                    <div class="max-md:hidden">
                        <livewire:team-switcher />
                    </div>
                    <x-aco.user-menu />
                </div>
            </div>
        </header>

        <main id="main" class="mx-auto max-w-[1440px] px-4 pt-6 pb-28 sm:px-6 md:pb-12 lg:px-8 lg:pt-8">
            {{ $slot }}
        </main>

        <nav class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t border-line bg-canvas/90 pb-[env(safe-area-inset-bottom)] backdrop-blur-md md:hidden" aria-label="{{ __('Main navigation') }}">
            @foreach ($tabs as $route)
                @php $item = $items[$route]; @endphp
                @php $current = request()->routeIs($item['match']); @endphp
                <a
                    href="{{ route($route) }}"
                    wire:navigate
                    @if ($current) aria-current="page" @endif
                    @class(['group flex h-16 flex-col items-center justify-center gap-1 text-2xs font-semibold focus-ring', 'text-ink' => $current, 'text-ink-subtle' => ! $current])
                >
                    <span @class(['relative grid h-7 w-11 place-items-center rounded-full', 'bg-ink text-surface' => $current])>
                        <flux:icon :icon="$item['icon']" variant="outline" class="size-5" />
                        @if (! empty($item['badge']))
                            <span aria-hidden="true" class="absolute top-0 inset-e-2 size-2 rounded-full bg-warning ring-2 ring-canvas"></span>
                        @endif
                    </span>
                    {{ $item['short'] ?? $item['label'] }}
                </a>
            @endforeach

            <flux:modal.trigger name="mobile-more">
                <button type="button" @class(['flex h-16 flex-col items-center justify-center gap-1 text-2xs font-semibold focus-ring', 'text-ink' => $inMore, 'text-ink-subtle' => ! $inMore])>
                    <span @class(['grid h-7 w-11 place-items-center rounded-full', 'bg-ink text-surface' => $inMore])>
                        <flux:icon.ellipsis-horizontal-circle class="size-5" />
                    </span>
                    {{ __('More') }}
                </button>
            </flux:modal.trigger>
        </nav>

        <x-aco.drawer name="mobile-more" position="bottom" :title="__('More')" class="md:hidden">
            <div class="space-y-5">
                <livewire:team-switcher />

                @foreach ($navigation as $group => $groupItems)
                    <div class="space-y-1">
                        <div class="eyebrow px-2 pb-1">{{ $group }}</div>
                        @foreach ($groupItems as $item)
                            <x-aco.nav-item :href="route($item['route'])" :icon="$item['icon']" :current="request()->routeIs($item['match'])" :badge="$item['badge'] ?? null">{{ $item['label'] }}</x-aco.nav-item>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </x-aco.drawer>
        <livewire:create-team-modal />
        <livewire:exercise-preview />
        <livewire:add-to-workout />
        <livewire:schedule-appointment />
        <x-aco.confirm-dialog />

        @persist('toast')
            <flux:toast.group position="bottom end" class="max-md:mb-16">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
