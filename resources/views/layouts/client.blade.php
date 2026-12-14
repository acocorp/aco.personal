@props(['title' => null])

@php
    $client = auth('client')->user();
    $profiles = count(session(App\Actions\Clients\SignIn::PROFILES, []));
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta name="referrer" content="no-referrer" />
        <meta name="robots" content="noindex, nofollow" />
        @include('partials.head')
        @livewireStyles
    </head>
    <body class="min-h-dvh">
        <div class="mx-auto flex min-h-dvh w-full max-w-xl flex-col px-4 pt-5 pb-10 sm:px-6 sm:pt-8">
            <header class="mb-8 flex items-center justify-between gap-3">
                <x-aco.brand :href="$client ? route('client.home') : null" />

                @if ($client)
                    <div class="flex items-center gap-1">
                        @if ($profiles > 1)
                            <flux:button size="sm" variant="ghost" icon="arrows-right-left" :href="route('client.profiles')" data-test="client-switch">{{ __('Switch profile') }}</flux:button>
                        @endif
                        <form method="POST" action="{{ route('client.logout') }}">
                            @csrf
                            <flux:button size="sm" variant="ghost" icon="arrow-right-start-on-rectangle" type="submit" data-test="client-logout">{{ __('Sign out') }}</flux:button>
                        </form>
                    </div>
                @endif
            </header>

            <main id="main" class="flex-1">
                {{ $slot }}
            </main>
        </div>

        @livewireScripts
        @fluxScripts
    </body>
</html>
