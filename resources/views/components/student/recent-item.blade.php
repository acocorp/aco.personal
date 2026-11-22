{{--
    One event of "Recent" (App\Data\RecentItem) on the follow-up's timeline: an icon
    for its type on the line (the type itself only for screen readers), the main line,
    a quote of up to two lines, then its context and author. Workouts open the logged
    workout drawer, sessions open the agenda's drawer, phases the Phases tab.
--}}
@props(['item', 'student'])

@php
    [$type, $icon] = match ($item->kind) {
        App\Data\RecentItem::SESSION => [__('Workout entry'), 'clipboard-document-check'],
        App\Data\RecentItem::APPOINTMENT => [__('Session entry'), 'calendar'],
        App\Data\RecentItem::NOTE => [__('Note entry'), 'chat-bubble-bottom-center-text'],
        App\Data\RecentItem::HEALTH => [__('Health entry'), 'heart'],
        App\Data\RecentItem::PHASE => [__('Phase entry'), 'rectangle-stack'],
        default => [__('Change entry'), 'pencil-square'],
    };
    $titleClass = match ($item->weight) {
        App\Enums\RecentWeight::Highlight => 'font-medium text-ink',
        App\Enums\RecentWeight::Normal => 'text-ink',
        App\Enums\RecentWeight::Discreet => 'text-ink-muted',
    };
    $interactive = 'text-start underline-offset-2 hover:underline focus-ring';
@endphp

<li {{ $attributes->only('wire:key')->class('relative flex min-w-0 gap-3 text-sm') }} data-test="recent-{{ $item->kind }}">
    <span aria-hidden="true" @class([
        'grid size-7 shrink-0 place-items-center rounded-full ring-1',
        'bg-surface-2 text-ink ring-line-strong' => $item->weight === App\Enums\RecentWeight::Highlight,
        'bg-surface text-ink-subtle ring-line' => $item->weight !== App\Enums\RecentWeight::Highlight,
    ])>
        <flux:icon :icon="$icon" variant="micro" class="size-3.5" />
    </span>

    <div class="min-w-0 flex-1 pt-1">
        <span class="sr-only">{{ $type }}:</span>

        @if ($item->title !== '')
            @if ($item->session)
                <button type="button" class="{{ $titleClass }} {{ $interactive }}" wire:click="$dispatch('open-workout-session', { ulid: '{{ $item->session->ulid }}' })">{{ $item->title }}</button>
            @elseif ($item->appointment)
                <a href="{{ route('agenda.index', ['visao' => 'dia', 'data' => $item->appointment->starts_at->toDateString(), 'atendimento' => $item->appointment->ulid]) }}" wire:navigate class="{{ $titleClass }} {{ $interactive }}">{{ $item->title }}</a>
            @elseif ($item->program)
                <a href="#fases" class="{{ $titleClass }} {{ $interactive }}">{{ $item->title }}</a>
            @else
                <span class="{{ $titleClass }}">{{ $item->title }}</span>
            @endif
        @endif

        @if ($item->quote)
            {{-- Without a title (a note) the quote is the main line; under a title it reads as a quote. --}}
            <blockquote @class(['line-clamp-2 whitespace-pre-line', 'text-ink' => $item->title === '', 'mt-1 border-s-2 border-line ps-2.5 text-ink-muted' => $item->title !== ''])>“{{ $item->quote }}”</blockquote>
        @endif

        @if ($item->context || $item->author)
            <p class="mt-0.5 text-xs tabular-nums text-ink-subtle"><x-aco.meta :items="[$item->context, $item->author]" /></p>
        @endif
    </div>
</li>
