{{--
    A phase's week at a glance: each weekday with the workouts planned for it,
    then the ones for any day. Each workout links to its builder.
    workouts: the phase's workouts, with items_count. done: ids of the workouts
    logged this week, marked with a check (the student's follow-up).
--}}
@props(['workouts', 'student', 'program', 'done' => []])

@php
    $byDay = $workouts->groupBy(fn ($workout) => $workout->weekday?->value ?? 0);
    $free = $byDay->get(0, collect());
@endphp

<div {{ $attributes->class('space-y-2') }}>
    {{-- Phones: only the days with a workout, one per line. --}}
    <ul class="divide-y divide-line overflow-hidden rounded-md border border-line sm:hidden">
        @foreach (App\Enums\Weekday::cases() as $day)
            @foreach ($byDay->get($day->value, collect()) as $workout)
                <li wire:key="week-phone-{{ $workout->id }}">
                    <a href="{{ route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout]) }}" wire:navigate class="flex items-center gap-3 px-2.5 py-2 text-sm transition-colors hover:bg-hover focus-ring">
                        <span @class(['w-9 text-2xs font-medium uppercase', 'text-ink' => now()->dayOfWeekIso === $day->value, 'text-ink-subtle' => now()->dayOfWeekIso !== $day->value])>{{ $day->short() }}</span>
                        <span class="min-w-0 flex-1 truncate font-medium text-ink">{{ $workout->title() }}</span>
                        @if (in_array($workout->id, $done, true))
                            <flux:icon.check variant="micro" class="size-3.5 shrink-0 text-success" />
                            <span class="sr-only">{{ __('Logged this week') }}</span>
                        @endif
                        <span class="text-xs text-ink-subtle">{{ trans_choice(':count exercise|:count exercises', $workout->items_count) }}</span>
                    </a>
                </li>
            @endforeach
        @endforeach
    </ul>

    <div class="hidden grid-cols-7 gap-px overflow-hidden rounded-md border border-line bg-line sm:grid">
        @foreach (App\Enums\Weekday::cases() as $day)
            @php
                $planned = $byDay->get($day->value, collect());
                $isToday = now()->dayOfWeekIso === $day->value;
            @endphp
            <div @class(['min-h-16 min-w-0 bg-surface p-1.5', 'bg-surface-2' => $isToday])>
                <div @class(['text-2xs font-medium uppercase', 'text-ink' => $isToday, 'text-ink-subtle' => ! $isToday])>{{ $day->short() }}</div>
                <div class="mt-1 space-y-1">
                    @foreach ($planned as $workout)
                        <a
                            href="{{ route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout]) }}"
                            wire:navigate
                            wire:key="week-{{ $workout->id }}"
                            title="{{ $workout->title() }} · {{ trans_choice(':count exercise|:count exercises', $workout->items_count) }}"
                            class="flex items-center gap-1 rounded bg-ink/8 px-1 py-0.5 text-[11px] leading-4 font-medium text-ink transition-colors hover:bg-ink/15 focus-ring"
                        >
                            <span class="min-w-0 truncate">{{ $workout->title() }}</span>
                            @if (in_array($workout->id, $done, true))
                                <flux:icon.check variant="micro" class="size-3 shrink-0 text-success" />
                                <span class="sr-only">{{ __('Logged this week') }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    @if ($free->isNotEmpty())
        <div class="flex flex-wrap items-center gap-1.5 text-xs text-ink-subtle">
            <span>{{ __('Any day') }}:</span>
            @foreach ($free as $workout)
                <a href="{{ route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout]) }}" wire:navigate wire:key="week-free-{{ $workout->id }}" class="inline-flex items-center gap-1 rounded bg-ink/8 px-1.5 py-0.5 font-medium text-ink hover:bg-ink/15 focus-ring">
                    {{ $workout->title() }}
                    @if (in_array($workout->id, $done, true))
                        <flux:icon.check variant="micro" class="size-3 text-success" />
                        <span class="sr-only">{{ __('Logged this week') }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
</div>
