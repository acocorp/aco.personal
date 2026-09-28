{{--
    One event of "Recent" (App\Data\RecentItem): its type (and author), the main
    line, its context and a quote of up to two lines. Workouts open the logged
    workout drawer, sessions open the agenda's drawer, phases the Training tab.
--}}
@props(['item', 'student'])

@php
    $type = match ($item->kind) {
        App\Data\RecentItem::SESSION => __('Workout entry'),
        App\Data\RecentItem::APPOINTMENT => __('Session entry'),
        App\Data\RecentItem::NOTE => __('Note entry'),
        App\Data\RecentItem::HEALTH => __('Health entry'),
        App\Data\RecentItem::PHASE => __('Phase entry'),
        default => __('Change entry'),
    };
    $titleClass = match ($item->weight) {
        App\Enums\RecentWeight::Highlight => 'font-medium text-ink',
        App\Enums\RecentWeight::Normal => 'text-ink',
        App\Enums\RecentWeight::Discreet => 'text-ink-muted',
    };
    $interactive = 'text-start underline-offset-2 hover:underline focus-ring';
@endphp

<li {{ $attributes->only('wire:key')->class('min-w-0 text-sm') }} data-test="recent-{{ $item->kind }}">
    <div class="text-2xs font-medium tracking-wide text-ink-subtle uppercase">
        <x-kronofit.meta :items="[$type, $item->author]" />
    </div>

    @if ($item->title !== '')
        <div class="mt-0.5">
            @if ($item->session)
                <button type="button" class="{{ $titleClass }} {{ $interactive }}" wire:click="$dispatch('open-workout-session', { ulid: '{{ $item->session->ulid }}' })">{{ $item->title }}</button>
            @elseif ($item->appointment)
                <a href="{{ route('agenda.index', ['visao' => 'dia', 'data' => $item->appointment->starts_at->toDateString(), 'atendimento' => $item->appointment->ulid]) }}" wire:navigate class="{{ $titleClass }} {{ $interactive }}">{{ $item->title }}</a>
            @elseif ($item->program)
                <a href="#treinos" class="{{ $titleClass }} {{ $interactive }}">{{ $item->title }}</a>
            @else
                <span class="{{ $titleClass }}">{{ $item->title }}</span>
            @endif
        </div>
    @endif

    @if ($item->context)
        <p class="mt-0.5 text-xs tabular-nums text-ink-subtle">{{ $item->context }}</p>
    @endif

    @if ($item->quote)
        <blockquote class="mt-1 line-clamp-2 border-s-2 border-line ps-2.5 whitespace-pre-line text-ink-muted">“{{ $item->quote }}”</blockquote>
    @endif
</li>
