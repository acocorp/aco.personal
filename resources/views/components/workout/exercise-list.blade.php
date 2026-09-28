{{--
    A workout's exercises, read only: order, picture, name, main muscles and the
    prescription (sets × reps, load, rest, notes). For who can see a workout but not
    edit it, and for public share pages; the builder edits with programs.workout-item.
    interactive: thumbs open the exercise details (needs livewire:exercise-preview).
--}}
@props(['items', 'interactive' => false])

<ol {{ $attributes->class('divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface') }} data-test="exercise-list">
    @foreach ($items as $item)
        @php
            $exercise = $item->exercise();
            $prescription = array_filter([
                $item->reps ? $item->sets.' × '.$item->reps : trans_choice(':count set|:count sets', $item->sets),
                $item->load,
                $item->rest_seconds ? __(':seconds s rest', ['seconds' => $item->rest_seconds]) : null,
            ]);
        @endphp
        <li class="flex gap-3 px-3 py-3 sm:px-4" data-test="exercise-list-item">
            <span class="w-5 shrink-0 pt-0.5 text-end text-xs font-medium tabular-nums text-ink-subtle">{{ $loop->iteration }}</span>
            <x-exercise.thumb :exercise="$exercise" :interactive="$interactive" />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-medium text-ink">{{ $exercise->name }}</p>
                <p class="text-xs text-ink-subtle">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}</p>
                <p class="mt-1 text-[13px] tabular-nums text-ink-muted">{{ implode(' · ', $prescription) }}</p>
                @if ($item->notes)
                    <p class="mt-0.5 text-xs text-ink-subtle">{{ $item->notes }}</p>
                @endif
            </div>
        </li>
    @endforeach
</ol>
