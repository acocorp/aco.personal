<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
<meta name="theme-color" content="#0b0b0b" media="(prefers-color-scheme: dark)" />
<meta name="theme-color" content="#f6f6f6" media="(prefers-color-scheme: light)" />

<title>
    {{ filled($title ?? null) ? __($title).' · '.config('app.name', 'aço.personal') : config('app.name', 'aço.personal') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])

{{-- aço.personal is dark first: a first visit starts dark; after that, the choice in Appearance (system included) holds. --}}
<script>
    try {
        if (localStorage.getItem('aco.appearance') === null) {
            localStorage.setItem('aco.appearance', 'seeded');
            localStorage.getItem('flux.appearance') ?? localStorage.setItem('flux.appearance', 'dark');
        }
    } catch (error) {}
</script>
@fluxAppearance
