<?php

namespace App\Support;

use App\Enums\Weekday;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

final class RelativeDay
{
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

    public static function around(CarbonInterface $day): string
    {
        return match (self::daysAgo($day)) {
            0 => __('Today'),
            -1 => __('Tomorrow'),
            1 => __('Yesterday'),
            default => Str::ucfirst($day->translatedFormat('D d/m')),
        };
    }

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

    public static function daysAgo(CarbonInterface $day): int
    {
        return (int) round($day->copy()->startOfDay()->diffInDays(today(), false));
    }
}
