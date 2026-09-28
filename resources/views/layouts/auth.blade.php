{{-- Sign in, sign up and account recovery: the brand, one column, nothing else to look at. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh">
        <div class="flex min-h-dvh flex-col px-6 py-8">
            <x-kronofit.brand :href="route('home')" class="self-center sm:self-start" />

            <main class="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center py-10">
                {{ $slot }}
            </main>

            <p class="text-center text-xs text-ink-subtle">{{ __('Students and workouts for personal trainers.') }}</p>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
