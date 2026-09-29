{{--
    A phase or a schedule in a list: a cover from its exercises' pictures (one, or four
    when there are enough), the name, facts, its workouts A, B, C... with small
    pictures, and who created it and when. The whole card opens it: href (a link)
    or action (a Livewire call). Slots: badges (by the name), description, tags
    (before the author) and actions (on the right, above the card's link).
    workouts: with their items loaded. meta: facts for one line, "a · b · c".
--}}
@props([
    'workouts',
    'title',
    'href' => null,
    'action' => null,
    'meta' => [],
    'author' => null,
    'createdAt' => null,
])

@php
    $catalog = app(App\Services\ExerciseCatalog::class);
    $shown = $workouts->take(6);
    $more = $workouts->count() - $shown->count();
    $pictures = $workouts->flatMap->items
        ->map(fn ($item) => $catalog->thumbnailFor($item->exercise()))
        ->filter()->unique()->values();
    $key = $attributes->get('wire:key', 'card');
    $titleClass = 'text-start text-sm font-semibold tracking-wide text-ink uppercase after:absolute after:inset-0 focus-visible:outline-none';
@endphp

<li {{ $attributes->class('group relative flex gap-4 px-4 py-4 transition-colors duration-150 ease-fluid hover:bg-hover has-[[data-card-target]:focus-visible]:bg-hover has-[[data-card-target]:focus-visible]:outline-2 has-[[data-card-target]:focus-visible]:-outline-offset-2 has-[[data-card-target]:focus-visible]:outline-focus') }}>
    <div class="relative grid size-16 shrink-0 grid-cols-2 gap-px overflow-hidden rounded-md bg-line ring-1 ring-line sm:size-20" aria-hidden="true" data-test="phase-card-cover">
        @if ($pictures->count() >= 4)
            @foreach ($pictures->take(4) as $src)
                <img src="{{ $src }}" alt="" loading="lazy" decoding="async" class="size-full bg-white object-cover" />
            @endforeach
        @elseif ($pictures->isNotEmpty())
            <img src="{{ $pictures->first() }}" alt="" loading="lazy" decoding="async" class="col-span-2 row-span-2 size-full bg-white object-cover" />
        @else
            <span class="col-span-2 row-span-2 grid place-items-center bg-surface-2 text-ink-subtle"><flux:icon.rectangle-stack variant="outline" class="size-6" /></span>
        @endif
    </div>

    <div class="min-w-0 flex-1 space-y-2">
        <div>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                @if ($href)
                    <a href="{{ $href }}" wire:navigate class="{{ $titleClass }}" data-card-target>{{ $title }}</a>
                @elseif ($action)
                    <button type="button" wire:click="{{ $action }}" class="{{ $titleClass }}" data-card-target>{{ $title }}</button>
                @else
                    <span class="text-sm font-semibold tracking-wide text-ink uppercase">{{ $title }}</span>
                @endif
                {{ $badges ?? '' }}
            </div>
            {{ $description ?? '' }}
        </div>

        <x-kronofit.meta class="text-xs tabular-nums text-ink-subtle" :items="$meta" />

        @if ($shown->isNotEmpty())
            <ul class="space-y-1 text-[13px] text-ink-muted">
                @foreach ($shown as $workout)
                    <li class="flex min-w-0 items-center gap-2" wire:key="{{ $key }}-workout-{{ $workout->id }}">
                        <span class="truncate">
                            <span class="font-semibold tabular-nums text-ink">{{ App\Models\ProgramTemplate::letter($loop->index) }}</span>
                            · {{ $workout->title() }}
                        </span>
                        @if ($workout->items->isNotEmpty())
                            <span class="hidden shrink-0 items-center gap-0.5 sm:flex" aria-hidden="true">
                                @foreach ($workout->items->take(5) as $item)
                                    <x-exercise.thumb :exercise="$item->exercise()" size="xs" :interactive="false" wire:key="{{ $key }}-thumb-{{ $item->id }}" />
                                @endforeach
                                @if ($workout->items->count() > 5)
                                    <span class="ps-1 text-2xs tabular-nums text-ink-subtle">+{{ $workout->items->count() - 5 }}</span>
                                @endif
                            </span>
                        @endif
                    </li>
                @endforeach
                @if ($more > 0)
                    <li class="text-ink-subtle">{{ trans_choice('+:count workout|+:count workouts', $more) }}</li>
                @endif
            </ul>
        @endif

        @if (isset($tags) || $author || $createdAt)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-subtle">
                {{ $tags ?? '' }}
                @if ($author)
                    <span class="inline-flex min-w-0 items-center gap-1.5" data-test="phase-card-author">
                        <flux:avatar :name="$author->name" :initials="$author->initials()" size="xs" class="shrink-0" />
                        <span class="truncate">{{ $author->name }}</span>
                    </span>
                @endif
                @if ($createdAt)
                    <span class="inline-flex items-center gap-1 tabular-nums" title="{{ __('Creation date') }}: {{ $createdAt->format('d/m/Y') }}" data-test="phase-card-created">
                        <flux:icon.calendar variant="micro" class="size-3.5 shrink-0" />
                        <span class="sr-only">{{ __('Creation date') }}:</span>
                        {{ $createdAt->format('d/m/Y') }}
                    </span>
                @endif
            </div>
        @endif
    </div>

    @isset($actions)
        <div class="relative z-10 flex shrink-0 items-start gap-1 self-start">
            {{ $actions }}
        </div>
    @endisset
</li>
