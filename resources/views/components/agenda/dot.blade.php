{{-- Color of an agenda layer. A phase end that needs renewing turns red. --}}
@props(['layer', 'attention' => false])

<span aria-hidden="true" {{ $attributes->class([
    'inline-block size-2 shrink-0 rounded-full',
    match ($layer) {
        App\Enums\AgendaLayer::Sessions => 'bg-sky-500',
        App\Enums\AgendaLayer::PhaseStarts => 'bg-lime-500',
        App\Enums\AgendaLayer::PhaseEnds => $attention ? 'bg-red-500' : 'bg-amber-500',
        App\Enums\AgendaLayer::NewStudents => 'bg-violet-500',
    },
]) }}></span>
