<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * Unit a phase length is counted in. A phase always ends the day before the same
 * point in the next unit: 4 weeks from 28/09 end on 25/10, 1 month on 27/10.
 */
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

    /**
     * A length in this unit, as said: "8 weeks", "1 month".
     */
    public function count(int $amount): string
    {
        return match ($this) {
            self::Days => trans_choice(':count day|:count days', $amount),
            self::Weeks => trans_choice(':count week|:count weeks', $amount),
            self::Months => trans_choice(':count month|:count months', $amount),
        };
    }

    /**
     * Longest phase in this unit: about a year.
     */
    public function max(): int
    {
        return match ($this) {
            self::Days => 366,
            self::Weeks => 52,
            self::Months => 12,
        };
    }

    /**
     * Last day of a phase of this many units starting on the date.
     */
    public function endsOn(CarbonInterface $startsOn, int $amount): CarbonInterface
    {
        $start = $startsOn->copy()->startOfDay();

        return match ($this) {
            self::Days => $start->addDays($amount - 1),
            self::Weeks => $start->addWeeks($amount)->subDay(),
            self::Months => $start->addMonthsNoOverflow($amount)->subDay(),
        };
    }

    /**
     * The same day this many units later: a task every 2 weeks from 28/09 comes back on
     * 12/10; every month from 31/01, on 28/02.
     */
    public function after(CarbonInterface $date, int $amount): CarbonInterface
    {
        $day = $date->copy()->startOfDay();

        return match ($this) {
            self::Days => $day->addDays($amount),
            self::Weeks => $day->addWeeks($amount),
            self::Months => $day->addMonthsNoOverflow($amount),
        };
    }

    /**
     * How many of this unit come closest to a phase from one date to another, both
     * included, between 1 and the most the unit allows. Switching units keeps the
     * period: 4 weeks from 28/09 become 28 days, or 1 month.
     */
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
     * The roundest way to say a period, both days included: whole months, whole
     * weeks, or days (uncapped, for a long phase created by date). 28/09 to 27/10
     * is 1 month; 28/09 to 08/11, 6 weeks.
     *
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
