{{-- A shared program template: what it is, how long, and its workouts in order. --}}
<x-layouts::public :title="$title">
    <div class="space-y-8">
        <header class="space-y-2">
            <div class="eyebrow">{{ __('Training schedule') }}</div>
            <h1 class="text-xl font-semibold tracking-wide text-ink uppercase sm:text-[1.375rem]" data-test="shared-title">{{ $template->name }}</h1>
            <x-kronofit.meta class="text-sm tabular-nums text-ink-muted" :items="[
                trans_choice(':count week|:count weeks', $template->duration_weeks),
                trans_choice(':count workout|:count workouts', $workouts->count()),
            ]" />
            @if ($template->description)
                <p class="max-w-2xl text-sm text-ink-muted">{{ $template->description }}</p>
            @endif
            @if ($template->tags)
                <div class="flex flex-wrap gap-1.5 pt-1">
                    @foreach ($template->tags as $tag)
                        <x-kronofit.chip>{{ $tag }}</x-kronofit.chip>
                    @endforeach
                </div>
            @endif
        </header>

        <x-kronofit.section :title="__('Workouts')">
            @if ($workouts->isEmpty())
                <x-kronofit.empty-state icon="queue-list" :title="__('This schedule has no workouts yet.')" />
            @else
                <x-kronofit.rows data-test="shared-workouts">
                    @foreach ($workouts as $workout)
                        @php $letter = App\Models\ProgramTemplate::letter($loop->index); @endphp
                        <x-kronofit.row :href="route('shared.template.workout', ['token' => $token, 'letter' => $letter])" :navigate="false" data-test="shared-workout">
                            <x-slot:leading>
                                <span class="grid size-10 place-items-center rounded-md bg-ink text-sm font-semibold text-canvas" aria-hidden="true">{{ $letter }}</span>
                            </x-slot:leading>
                            <span class="sr-only">{{ $letter }} · </span><span class="uppercase tracking-wide">{{ $workout->title() }}</span>
                            <x-slot:meta>
                                {{ implode(' · ', array_filter([trans_choice(':count exercise|:count exercises', $workout->items_count), $workout->weekday?->label()])) }}
                                @include('pages.templates.workout-focus', ['activation' => $activations[$workout->id]])
                            </x-slot:meta>
                            <x-slot:trailing>
                                @if ($workout->items_count)
                                    <x-exercise.body-map :activation="$activations[$workout->id]" class="h-12" />
                                @endif
                                <span class="text-sm text-ink-muted max-sm:sr-only">{{ __('Open workout') }}</span>
                                <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" />
                            </x-slot:trailing>
                        </x-kronofit.row>
                    @endforeach
                </x-kronofit.rows>
            @endif
        </x-kronofit.section>
    </div>
</x-layouts::public>
