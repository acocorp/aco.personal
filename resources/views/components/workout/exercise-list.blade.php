@props(['items', 'interactive' => false])

<ol {{ $attributes->class('divide-y divide-line overflow-hidden card') }} data-test="exercise-list">
    @foreach (App\Data\Block::split($items) as $block)
        @foreach ($block->items as $index => $item)
            @php
                $exercise = $item->exercise();
                $prescription = array_filter([
                    $item->reps ? $item->sets.' × '.$item->reps : trans_choice(':count set|:count sets', $item->sets),
                    $item->load,
                    $item->rest_seconds && ! $item->linked ? __(':seconds s rest', ['seconds' => $item->rest_seconds]) : null,
                ]);
            @endphp
            <x-workout.step :place="$block->place($index)" :summary="$block->summary()" row="gap-3 px-3 py-3 sm:px-4" data-test="exercise-list-item">
                <span @class(['w-5 shrink-0 pt-0.5 text-end text-xs tabular-nums', 'font-bold text-ink' => $block->superset(), 'font-medium text-ink-subtle' => ! $block->superset()])>{{ $block->label($index) }}</span>
                <x-exercise.thumb :exercise="$exercise" :interactive="$interactive" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-ink">{{ $exercise->name }}</p>
                    <p class="text-xs text-ink-subtle">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}</p>
                    <p class="mt-1 text-[13px] tabular-nums text-ink-muted">{{ implode(' · ', $prescription) }}</p>
                    @if ($item->notes)
                        <p class="mt-0.5 text-xs text-ink-subtle">{{ $item->notes }}</p>
                    @endif
                </div>
            </x-workout.step>
        @endforeach
    @endforeach
</ol>
