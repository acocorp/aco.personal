<?php

namespace App\Enums;

enum TaskPriority: int implements Toned
{
    case Low = 1;
    case Normal = 2;
    case High = 3;
    case Urgent = 4;

    public function label(): string
    {
        return match ($this) {
            self::Low => __('Low'),
            self::Normal => __('Normal'),
            self::High => __('High'),
            self::Urgent => __('Urgent'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Low, self::Normal => Tone::Neutral,
            self::High => Tone::Warning,
            self::Urgent => Tone::Danger,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Low => 'chevron-down',
            self::Normal => 'minus',
            self::High => 'chevron-up',
            self::Urgent => 'chevron-double-up',
        };
    }
}
