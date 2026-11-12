{{-- The public front door: what aço.personal is, and the way in. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => null])
    </head>
    <body class="min-h-dvh">
        <div class="mx-auto flex min-h-dvh max-w-5xl flex-col px-6 py-6 lg:px-8">
            <header class="flex items-center justify-between gap-4">
                <x-aco.brand />

                @if (Route::has('login'))
                    <nav class="flex items-center gap-2">
                        @auth
                            <flux:button size="sm" variant="primary" :href="route('dashboard')">{{ __('Go to dashboard') }}</flux:button>
                        @else
                            <flux:button size="sm" variant="ghost" :href="route('login')">{{ __('Log in') }}</flux:button>
                            @if (Route::has('register'))
                                <flux:button size="sm" variant="primary" :href="route('register')">{{ __('Sign up') }}</flux:button>
                            @endif
                        @endauth
                    </nav>
                @endif
            </header>

            <main class="flex flex-1 flex-col justify-center py-16">
                <p class="eyebrow">{{ __('For personal trainers') }}</p>
                <h1 class="mt-3 max-w-2xl text-3xl leading-tight font-semibold tracking-tight text-ink sm:text-4xl">
                    {{ __('Your students, their workouts and your week, in one place.') }}
                </h1>
                <p class="mt-4 max-w-xl text-base text-ink-muted">
                    {{ __('Build phases and workouts from an exercise library that speaks gym, log each session with the last load at hand, and see who needs you today.') }}
                </p>

                <dl class="mt-12 grid gap-px overflow-hidden rounded-lg border border-line bg-line sm:grid-cols-3">
                    @foreach ([
                        ['calendar-days', __('Agenda'), __('Sessions, phases ending and new students on one calendar.')],
                        ['users', __('Students'), __('Restrictions checked while you build the workout.')],
                        ['bolt', __('Exercises'), __('Search the way you talk at the gym, with pictures and the body map.')],
                    ] as [$icon, $name, $text])
                        <div class="bg-canvas p-5">
                            <dt class="flex items-center gap-2 text-sm font-semibold text-ink">
                                <flux:icon :icon="$icon" variant="mini" class="size-4 text-ink-subtle" />
                                {{ $name }}
                            </dt>
                            <dd class="mt-1.5 text-sm text-ink-muted">{{ $text }}</dd>
                        </div>
                    @endforeach
                </dl>
            </main>

            <footer class="text-xs text-ink-subtle">© {{ now()->year }} {{ config('app.name', 'aço.personal') }}</footer>
        </div>

        @fluxScripts
    </body>
</html>
