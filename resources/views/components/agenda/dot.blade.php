@props(['layer', 'attention' => false])

<span aria-hidden="true" {{ $attributes->class([
    'inline-block size-2 shrink-0 rounded-full',
    match ($layer) {
        App\Enums\AgendaLayer::Sessions => 'bg-ink',
        App\Enums\AgendaLayer::PhaseStarts => 'ring-2 ring-inset ring-ink',
        App\Enums\AgendaLayer::PhaseEnds => $attention ? 'bg-danger' : 'bg-warning',
        App\Enums\AgendaLayer::NewStudents => 'bg-ink-subtle',
    },
]) }}></span>
