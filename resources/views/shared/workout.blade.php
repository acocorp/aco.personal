{{-- A shared workout of a program template: its exercises in order and the areas they train. --}}
<x-layouts::public :title="$title">
    <div class="space-y-8">
        <header class="space-y-2">
            @if ($back)
                <a href="{{ $back }}" class="inline-flex items-center gap-1 rounded-md text-sm text-ink-subtle hover:text-ink focus-ring" data-test="shared-back">
                    <flux:icon.arrow-left variant="micro" class="size-3.5" />{{ $templateName }}
                </a>
            @elseif ($templateName)
                <div class="text-sm text-ink-subtle">{{ $templateName }}</div>
            @endif
            <div class="eyebrow">{{ __('Workout :label', ['label' => $letter]) }}</div>
            <h1 class="text-xl font-semibold tracking-wide text-ink uppercase sm:text-[1.375rem]" data-test="shared-title">{{ $workout->title() }}</h1>
            <x-kronofit.meta class="text-sm tabular-nums text-ink-muted" :items="[
                trans_choice(':count exercise|:count exercises', $items->count()),
                $workout->weekday?->label(),
            ]" />
        </header>

        <x-kronofit.section :title="__('Exercises')">
            @if ($items->isEmpty())
                <x-kronofit.empty-state icon="queue-list" :title="__('This workout has no exercises yet.')" />
            @else
                <x-workout.exercise-list :items="$items" />
            @endif
        </x-kronofit.section>

        @if ($items->isNotEmpty())
            <x-kronofit.section :title="__('Muscle activation')" :description="__('Areas this workout trains, by number of exercises.')">
                <x-workout.activation-map :activation="$activation" />
            </x-kronofit.section>
        @endif
    </div>
</x-layouts::public>
