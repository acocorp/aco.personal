@props([
    'letter',
    'title',
    'eyebrow',
    'done',
    'total',
    'minutes' => null,
    'volume' => 0.0,
    'rows' => [],
    'heading' => 'h2',
])

<div {{ $attributes->class('space-y-6')->merge(['data-test' => 'workout-recap']) }}>
    <section class="relative card dark space-y-4 overflow-hidden p-5">
        <span aria-hidden="true" class="pointer-events-none absolute -top-9 -end-1 headline text-[13rem] leading-none text-surface-2 select-none">{{ $letter }}</span>
        <div class="relative space-y-1.5">
            <div class="eyebrow first-letter:uppercase">{{ $eyebrow }}</div>
            <{{ $heading }} class="headline text-[2.5rem] leading-none tracking-wide text-ink uppercase">{{ $title }}</{{ $heading }}>
        </div>
        <dl class="relative grid grid-cols-3 gap-2">
            <div class="rounded-xl bg-surface-2 p-3">
                <dt class="eyebrow">{{ __('Duration') }}</dt>
                <dd class="mt-1 headline text-[1.75rem] leading-none text-ink">
                    @if ($minutes !== null)
                        {{ $minutes }}<span class="ms-0.5 text-base text-ink-subtle">min</span>
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div class="rounded-xl bg-surface-2 p-3">
                <dt class="eyebrow">{{ __('Sets') }}</dt>
                <dd class="mt-1 headline text-[1.75rem] leading-none text-ink">{{ $done }}/{{ $total }}</dd>
            </div>
            <div class="rounded-xl bg-surface-2 p-3">
                <dt class="eyebrow">{{ __('Volume') }}</dt>
                <dd class="mt-1 headline text-[1.75rem] leading-none text-ink">
                    @if ($volume >= 1000)
                        {{ App\Models\SessionItemLog::formatKilograms(round($volume / 1000, 1)) }}<span class="ms-0.5 text-base text-ink-subtle">t</span>
                    @else
                        {{ App\Models\SessionItemLog::formatKilograms($volume) }}<span class="ms-0.5 text-base text-ink-subtle">kg</span>
                    @endif
                </dd>
            </div>
        </dl>
    </section>

    <x-aco.section :title="__('What you did')">
        <ol class="divide-y divide-line overflow-hidden card" data-test="workout-recap-list">
            @foreach ($rows as $row)
                <x-workout.step :place="$row['place']" :summary="$row['summary']" row="gap-3 px-3 py-3 sm:px-4" wire:key="recap-{{ $loop->index }}" data-test="workout-recap-item">
                    <span @class(['w-5 shrink-0 pt-0.5 text-end text-xs tabular-nums', 'font-bold text-ink' => $row['place'], 'font-medium text-ink-subtle' => ! $row['place']])>{{ $row['label'] }}</span>
                    <span @class(['relative h-fit shrink-0', 'opacity-40 grayscale' => ! $row['done']])>
                        <x-exercise.thumb :exercise="$row['exercise']" :interactive="false" />
                        @if ($row['done'])
                            <span class="absolute -end-1 -bottom-1 grid size-5 place-items-center rounded-full bg-ink text-surface ring-2 ring-surface">
                                <flux:icon.check variant="micro" class="size-3" />
                            </span>
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <p @class(['text-sm font-medium', 'text-ink' => $row['done'], 'text-ink-subtle line-through' => ! $row['done']])>{{ $row['name'] }}</p>
                            @if ($row['technique'])
                                <x-aco.badge tone="solid">{{ $row['technique'] }}</x-aco.badge>
                            @endif
                        </div>
                        <p class="mt-0.5 text-[13px] tabular-nums text-ink-muted">{{ $row['done'] ? $row['line'] : __('Not done') }}</p>
                        @if (count(array_unique($row['sets'])) > 1)
                            <p class="text-xs tabular-nums text-ink-subtle">{{ implode(' · ', $row['sets']) }}</p>
                        @endif
                        @if ($row['note'])
                            <p class="mt-0.5 text-xs text-ink-muted">“{{ $row['note'] }}”</p>
                        @endif
                    </div>
                    @if (($row['gain'] ?? 0) > 0 || $row['feeling'])
                        <div class="flex shrink-0 flex-col items-end gap-1">
                            @if (($row['gain'] ?? 0) > 0)
                                <x-aco.badge tone="solid">+{{ App\Models\SessionItemLog::formatKilograms($row['gain']) }} kg</x-aco.badge>
                            @endif
                            @if ($row['feeling'])
                                <x-aco.status :value="$row['feeling']" />
                            @endif
                        </div>
                    @endif
                </x-workout.step>
            @endforeach
        </ol>
    </x-aco.section>

    {{ $slot }}
</div>
