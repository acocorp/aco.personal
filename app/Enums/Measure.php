<?php

namespace App\Enums;

enum Measure: string
{
    case Reps = 'reps';
    case Time = 'time';

    public function label(): string
    {
        return match ($this) {
            self::Reps => __('Reps'),
            self::Time => __('Timed'),
        };
    }

    public static function duration(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => $seconds.'s',
            $seconds % 60 === 0 => intdiv($seconds, 60).'min',
            default => intdiv($seconds, 60).'min'.($seconds % 60).'s',
        };
    }
}
