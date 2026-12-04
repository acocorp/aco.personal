@props(['program', 'student', 'last'])

@php
    $status = $program->status();
    $tone = match ($status) {
        App\Enums\ProgramStatus::Expiring => 'warning',
        App\Enums\ProgramStatus::Expired => 'danger',
        default => 'success',
    };
    $week = __('Week :week of :weeks', ['week' => $program->week(), 'weeks' => $program->weeks()]);
@endphp

<section {{ $attributes->class('card') }} data-test="student-phase">
    <div class="flex flex-wrap items-start justify-between gap-3 px-5 pt-5">
        <div class="min-w-0">
            <div class="eyebrow">{{ __('Current phase') }}</div>
            <a href="{{ route('programs.show', ['student' => $student, 'program' => $program]) }}" wire:navigate class="mt-0.5 block truncate rounded-md font-display text-[1.875rem] leading-8 font-bold text-ink hover:underline focus-ring">{{ $program->name }}</a>
            <div class="mt-0.5 text-[13px] text-ink-subtle tabular-nums">
                {{ $program->starts_on->format('d/m') }} – {{ $program->ends_on->format('d/m') }} · {{ trans_choice(':count workout|:count workouts', $program->workouts->count()) }}
            </div>
        </div>
        <x-aco.status :value="$status" />
    </div>

    <div class="px-5 pt-4 pb-5">
        <div class="mb-2 flex justify-between gap-3 text-[13px] text-ink-muted">
            <span>{{ $week }}</span>
            @if ($status !== App\Enums\ProgramStatus::Expired)
                <span>{{ trans_choice(':count day left|:count days left', $program->daysLeft()) }}</span>
            @endif
        </div>
        <x-aco.segments :done="$status === App\Enums\ProgramStatus::Scheduled ? 0 : $program->week()" :total="$program->weeks()" :tone="$tone" :label="$week" />
    </div>

    @if ($program->workouts->isNotEmpty())
        <div class="grid gap-3 px-5 pb-5 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($program->workouts as $workout)
                <a
                    href="{{ route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout]) }}"
                    wire:navigate
                    wire:key="phase-workout-{{ $workout->id }}"
                    class="flex flex-col overflow-hidden rounded-xl border border-line bg-surface-2 transition-colors duration-150 ease-fluid hover:border-line-strong focus-ring"
                >
                    <div class="flex items-center justify-between gap-2 px-4 pt-3">
                        <span class="headline text-[2rem] leading-none text-ink">{{ $workout->label }}</span>
                        <span class="flex flex-wrap justify-end gap-1">
                            @foreach ($workout->weekdays as $day)
                                <span class="rounded-full bg-selected px-2 py-0.5 text-2xs font-bold tracking-wider text-ink-muted uppercase">{{ $day->short() }}</span>
                            @endforeach
                        </span>
                    </div>

                    <div class="grid h-32 place-items-center py-2">
                        @if ($workout->items->isNotEmpty())
                            <x-exercise.body-map :activation="app(App\Actions\Programs\SummarizeActivation::class)->handle($workout->items->map->exercise())" class="h-full" />
                        @else
                            <span class="text-xs text-ink-subtle">{{ __('No exercises yet') }}</span>
                        @endif
                    </div>

                    <div class="px-4 pb-3">
                        <div class="truncate text-[15px] font-semibold text-ink">{{ $workout->title() }}</div>
                        <div class="text-[12.5px] text-ink-subtle">{{ trans_choice(':count exercise|:count exercises', $workout->items->count()) }}</div>
                    </div>

                    <div class="mt-auto border-t border-line px-4 py-2.5 text-[12.5px] text-ink-muted">
                        @if ($last->has($workout->id))
                            {{ __('Last: :date', ['date' => Illuminate\Support\Facades\Date::parse($last->get($workout->id))->translatedFormat('D, d/m')]) }}
                        @else
                            {{ __('Not done yet') }}
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</section>
