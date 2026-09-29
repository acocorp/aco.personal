<?php

namespace App\Enums;

/**
 * How urgent a task is. Backed by its rank, so ordering by it puts the most urgent last.
 */
enum TaskPriority: int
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

    /**
     * Tone of the priority badge: only high and urgent call for attention.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Low, self::Normal => 'neutral',
            self::High => 'warning',
            self::Urgent => 'danger',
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
