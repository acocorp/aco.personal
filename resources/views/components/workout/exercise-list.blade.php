@props(['items', 'interactive' => false])

<ol {{ $attributes->class('divide-y divide-line overflow-hidden card') }} data-test="exercise-list">
    @foreach (App\Data\Block::split($items) as $block)
        @foreach ($block->items as $index => $item)
            @php
                $exercise = $item->exercise();
            @endphp
            <x-workout.step :place="$block->place($index)" :summary="$block->summary()" row="gap-3 px-3 py-3 sm:px-4" data-test="exercise-list-item">
                <span @class(['w-5 shrink-0 pt-0.5 text-end text-xs tabular-nums', 'font-bold text-ink' => $block->superset(), 'font-medium text-ink-subtle' => ! $block->superset()])>{{ $block->label($index) }}</span>
                <x-exercise.thumb :exercise="$exercise" :interactive="$interactive" />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <p class="text-sm font-medium text-ink">{{ $exercise->name }}</p>
                        @if ($item->technique)
                            <x-aco.badge tone="solid" data-test="exercise-list-technique">{{ $item->technique->name }}</x-aco.badge>
                            <x-aco.info :label="__('What :name is', ['name' => $item->technique->name])">
                                <p class="font-medium">{{ $item->technique->name }}</p>
                                <p class="mt-1 text-[13px] text-ink-muted">{{ $item->technique->description }}</p>
                            </x-aco.info>
                        @endif
                    </div>
                    <p class="text-xs text-ink-subtle">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}</p>
                    <p class="mt-1 text-[13px] tabular-nums text-ink-muted">{{ $item->prescription() }}</p>
                    @if ($item->notes)
                        <p class="mt-0.5 text-xs text-ink-subtle">{{ $item->notes }}</p>
                    @endif
                </div>
            </x-workout.step>
        @endforeach
    @endforeach
</ol>
