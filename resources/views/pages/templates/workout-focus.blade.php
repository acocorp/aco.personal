{{--
    The focus of a template workout: the areas most of its exercises train as a
    main muscle, with how many. Shared by the editor and the public schedule page.
    Expects $activation (WorkoutActivation).
--}}
@if ($focus = $activation->focus())
    <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-muted" data-test="workout-focus">
        <span class="eyebrow">{{ __('Focus') }}</span>
        @foreach ($focus as $region)
            <span class="inline-flex items-center gap-1">
                <span class="size-2 rounded-sm" style="background: {{ $region->color() }}" aria-hidden="true"></span>{{ $region->name }}
                <span class="tabular-nums text-ink-subtle">{{ count($region->primary) }}</span>
            </span>
        @endforeach
    </p>
@endif
