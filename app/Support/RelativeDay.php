<?php

namespace App\Support;

use App\Enums\Weekday;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Days written the way a personal says them: "today", "yesterday", "3 days ago",
 * a weekday this week, and only then the date.
 */
final class RelativeDay
{
    /**
     * A heading for past days: Today, Yesterday, 3 days ago, then Mon 21/09.
     */
    public static function heading(CarbonInterface $day): string
    {
        $days = self::daysAgo($day);

        return match (true) {
            $days === 0 => __('Today'),
            $days === 1 => __('Yesterday'),
            $days > 1 && $days < 7 => trans_choice(':count day ago|:count days ago', $days),
            default => Str::ucfirst($day->translatedFormat('D d/m')),
        };
    }

    /**
     * A day around today, for sessions: Today, Tomorrow, Yesterday, then Mon 21/09.
     */
    public static function around(CarbonInterface $day): string
    {
        return match (self::daysAgo($day)) {
            0 => __('Today'),
            -1 => __('Tomorrow'),
            1 => __('Yesterday'),
            default => Str::ucfirst($day->translatedFormat('D d/m')),
        };
    }

    /**
     * A recent day inside a sentence: today, yesterday, the weekday within the week, then 21/09.
     */
    public static function inSentence(CarbonInterface $day): string
    {
        $days = self::daysAgo($day);

        return match (true) {
            $days === 0 => __('today'),
            $days === 1 => __('yesterday'),
            $days > 1 && $days < 7 => Str::lower(Weekday::from($day->dayOfWeekIso)->label()),
            default => $day->format('d/m'),
        };
    }

    /**
     * Whole days from the day to today: 0 today, 1 yesterday, negative in the future.
     */
    public static function daysAgo(CarbonInterface $day): int
    {
        return (int) round($day->copy()->startOfDay()->diffInDays(today(), false));
    }
}
