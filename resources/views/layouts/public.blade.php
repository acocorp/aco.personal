{{--
    Public pages behind a share link: the brand and one readable column. No
    navigation, no account, nothing about the team. The token is in the URL, so the
    page sends no referrer (exercise pictures load from another host) and asks
    search engines to stay away. footer replaces the read-only note (the sign-up form is not read only).
--}}
@props(['title' => null, 'footer' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        <meta name="referrer" content="no-referrer" />
        <meta name="robots" content="noindex, nofollow" />
        @include('partials.head')
        @livewireStyles
    </head>
    <body class="min-h-dvh">
        <div class="mx-auto flex min-h-dvh w-full max-w-3xl flex-col px-4 pt-5 pb-10 sm:px-6 sm:pt-8">
            <header class="mb-8">
                <x-aco.brand />
            </header>

            <main id="main" class="flex-1">
                {{ $slot }}
            </main>

            <footer class="mt-12 border-t border-line pt-4 text-xs text-ink-subtle">
                {{ $footer ?? __('Shared with :app. Read only.', ['app' => config('app.name', 'aço.personal')]) }}
            </footer>
        </div>

        @livewireScripts
        @fluxScripts
    </body>
</html>
