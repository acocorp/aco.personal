@props([
    'title',
    'description' => null,
])

<div class="space-y-1.5">
    <h1 class="text-xl font-semibold tracking-tight text-ink">{{ $title }}</h1>
    @if ($description)
        <p class="text-sm text-ink-muted">{{ $description }}</p>
    @endif
</div>
