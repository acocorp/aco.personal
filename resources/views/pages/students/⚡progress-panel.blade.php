<?php

use App\Actions\Students\SummarizeFrequency;
use App\Actions\Students\SummarizeLoadProgression;
use App\Models\SessionItemLog;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * How the student is doing over time, from what was logged: workouts per week,
 * attendance, and the load lifted in each exercise. Lazy: it loads when its tab shows.
 */
new class extends Component {
    public const WEEKS = 12;

    #[Locked]
    public Student $student;

    public function mount(Student $student): void
    {
        $this->student = $student;
    }

    /**
     * @return array{weeks: list<array{start: \Carbon\CarbonInterface, count: int}>, last30: int, attended: int, missed: int}
     */
    #[Computed]
    public function frequency(): array
    {
        return app(SummarizeFrequency::class)->handle($this->student, self::WEEKS);
    }

    /**
     * @return Collection<int, array{key: string, name: string, sessions: int, first: float, last: float, max: float, lastOn: CarbonImmutable, series: list<float>}>
     */
    #[Computed]
    public function loads(): Collection
    {
        return app(SummarizeLoadProgression::class)->handle($this->student);
    }

    public function placeholder(): string
    {
        return <<<'HTML'
        <div class="space-y-4" aria-busy="true">
            <div class="h-20 animate-pulse rounded-lg bg-surface-2"></div>
            <div class="h-40 animate-pulse rounded-lg bg-surface-2"></div>
        </div>
        HTML;
    }
}; ?>

@php
    $frequency = $this->frequency;
    $weeks = collect($frequency['weeks']);
    $average = round($weeks->avg('count'), 1);
    $sessionsTotal = $frequency['attended'] + $frequency['missed'];
    $kg = fn (float $value) => App\Models\SessionItemLog::formatKilograms($value).' kg';
@endphp

<div class="space-y-8" data-test="student-progress">
    <div class="grid grid-cols-1 divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface sm:grid-cols-3 sm:divide-x sm:divide-y-0">
        <x-kronofit.stat :label="__('Last 30 days')" :value="$frequency['last30']" :hint="trans_choice('workout logged|workouts logged', $frequency['last30'])" />
        <x-kronofit.stat :label="__('Weekly average')" :value="Illuminate\Support\Number::format($average, maxPrecision: 1)" :hint="trans_choice('over the last :count week|over the last :count weeks', $this::WEEKS)" />
        <x-kronofit.stat
            :label="__('Attendance')"
            :value="$sessionsTotal ? (int) round($frequency['attended'] / $sessionsTotal * 100).'%' : '—'"
            :tone="$sessionsTotal && $frequency['attended'] / $sessionsTotal < 0.7 ? 'warning' : null"
            :hint="$sessionsTotal ? __(':attended of :total sessions in 30 days', ['attended' => $frequency['attended'], 'total' => $sessionsTotal]) : __('No sessions in the last 30 days.')"
        />
    </div>

    <x-kronofit.section :title="__('Workouts per week')">
        <x-kronofit.panel>
            <x-kronofit.bars
                class="h-32"
                :label="__('Workouts per week in the last :count weeks: :values', ['count' => $this::WEEKS, 'values' => $weeks->pluck('count')->implode(', ')])"
                :bars="$weeks->map(fn ($week) => [__('Week of :date', ['date' => $week['start']->format('d/m')]), $week['count']])->all()"
                :from="$weeks->first()['start']->format('d/m')"
                :to="__('This week')"
            />
        </x-kronofit.panel>
    </x-kronofit.section>

    <x-kronofit.section :title="__('Load by exercise')" :description="__('From the loads logged in each workout, in kilograms.')">
        @if ($this->loads->isEmpty())
            <x-kronofit.empty-state icon="chart-bar" :title="__('No loads logged yet.')" :description="__('Log workouts with the load lifted to follow its progress here.')" />
        @else
            <div class="overflow-x-auto rounded-lg border border-line bg-surface">
                <table class="w-full min-w-144 text-sm">
                    <thead class="border-b border-line bg-surface-2">
                        <tr>
                            <th scope="col" class="eyebrow px-4 py-2 text-start">{{ __('Exercise') }}</th>
                            <th scope="col" class="eyebrow px-3 py-2 text-end">{{ __('Workouts') }}</th>
                            <th scope="col" class="eyebrow px-3 py-2 text-end">{{ __('First') }}</th>
                            <th scope="col" class="eyebrow px-3 py-2 text-end">{{ __('Latest') }}</th>
                            <th scope="col" class="eyebrow px-3 py-2 text-end">{{ __('Variation') }}</th>
                            <th scope="col" class="eyebrow px-4 py-2 text-start">{{ __('Trend') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($this->loads as $load)
                            @php
                                $change = $load['last'] - $load['first'];
                            @endphp
                            <tr wire:key="load-{{ $load['key'] }}">
                                <th scope="row" class="px-4 py-2.5 text-start font-medium text-ink">
                                    {{ $load['name'] }}
                                    <div class="text-xs font-normal text-ink-subtle">{{ __('Last: :when', ['when' => $load['lastOn']->format('d/m')]) }} · {{ __('Best: :load', ['load' => $kg($load['max'])]) }}</div>
                                </th>
                                <td class="px-3 py-2.5 text-end tabular-nums text-ink-muted">{{ $load['sessions'] }}</td>
                                <td class="px-3 py-2.5 text-end tabular-nums text-ink-muted">{{ $kg($load['first']) }}</td>
                                <td class="px-3 py-2.5 text-end tabular-nums text-ink">{{ $kg($load['last']) }}</td>
                                <td @class([
                                    'px-3 py-2.5 text-end font-medium tabular-nums',
                                    'text-success' => $change > 0,
                                    'text-danger' => $change < 0,
                                    'text-ink-subtle' => $change == 0,
                                ])>{{ $change > 0 ? '+' : ($change < 0 ? '−' : '') }}{{ $change == 0 ? '0' : $kg(abs($change)) }}</td>
                                <td class="px-4 py-2.5">
                                    <x-kronofit.sparkline :values="$load['series']" :label="__('Latest loads of :name: :values', ['name' => $load['name'], 'values' => collect($load['series'])->map($kg)->implode(', ')])" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-kronofit.section>
</div>
