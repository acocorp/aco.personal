<?php

namespace App\Enums;

use Carbon\CarbonInterface;

enum DurationUnit: string
{
    case Days = 'days';
    case Weeks = 'weeks';
    case Months = 'months';

    public function label(): string
    {
        return match ($this) {
            self::Days => __('Days'),
            self::Weeks => __('Weeks'),
            self::Months => __('Months'),
        };
    }

    public function count(int $amount): string
    {
        return match ($this) {
            self::Days => trans_choice(':count day|:count days', $amount),
            self::Weeks => trans_choice(':count week|:count weeks', $amount),
            self::Months => trans_choice(':count month|:count months', $amount),
        };
    }

    public function max(): int
    {
        return match ($this) {
            self::Days => 366,
            self::Weeks => 52,
            self::Months => 12,
        };
    }

    public function endsOn(CarbonInterface $startsOn, int $amount): CarbonInterface
    {
        $start = $startsOn->copy()->startOfDay();

        return match ($this) {
            self::Days => $start->addDays($amount - 1),
            self::Weeks => $start->addWeeks($amount)->subDay(),
            self::Months => $start->addMonthsNoOverflow($amount)->subDay(),
        };
    }

    public function after(CarbonInterface $date, int $amount): CarbonInterface
    {
        $day = $date->copy()->startOfDay();

        return match ($this) {
            self::Days => $day->addDays($amount),
            self::Weeks => $day->addWeeks($amount),
            self::Months => $day->addMonthsNoOverflow($amount),
        };
    }

    public function amountBetween(CarbonInterface $startsOn, CarbonInterface $endsOn): int
    {
        $start = $startsOn->copy()->startOfDay();
        $end = $endsOn->copy()->startOfDay();
        $days = (int) round($start->diffInDays($end)) + 1;

        $amount = match ($this) {
            self::Days => $days,
            self::Weeks => (int) round($days / 7),
            self::Months => collect(range(1, $this->max()))
                ->sortBy(fn (int $months) => abs($this->endsOn($start, $months)->diffInDays($end)))
                ->first(),
        };

        return max(1, min($amount, $this->max()));
    }

    /**
     * @return array{self, int}
     */
    public static function fit(CarbonInterface $startsOn, CarbonInterface $endsOn): array
    {
        foreach ([self::Months, self::Weeks] as $unit) {
            $amount = $unit->amountBetween($startsOn, $endsOn);

            if ($unit->endsOn($startsOn, $amount)->isSameDay($endsOn)) {
                return [$unit, $amount];
            }
        }

        return [self::Days, max(1, (int) round($startsOn->copy()->startOfDay()->diffInDays($endsOn->copy()->startOfDay())) + 1)];
    }
}
