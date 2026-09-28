{{--
    A group of fields in a long form, with what it is about on the left (on top on
    phones). Sections follow each other separated by hairlines; no cards inside cards.
--}}
@props([
    'title',
    'description' => null,
])

<section {{ $attributes->class('grid gap-x-10 gap-y-4 border-t border-line py-6 first:border-t-0 first:pt-0 last:pb-0 md:grid-cols-[13rem_minmax(0,1fr)]') }}>
    <div>
        <h2 class="text-sm font-semibold text-ink">{{ $title }}</h2>
        @if ($description)
            <p class="mt-1 text-sm text-ink-muted">{{ $description }}</p>
        @endif
    </div>

    <div class="min-w-0 space-y-5">
        {{ $slot }}
    </div>
</section>
