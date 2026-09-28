<?php

namespace App\Enums;

enum RestrictionSeverity: string
{
    case Avoid = 'avoid';
    case Caution = 'caution';

    public function label(): string
    {
        return match ($this) {
            self::Avoid => __('Avoid'),
            self::Caution => __('Caution'),
        };
    }

    /**
     * Tone of the severity badge (components/kronofit/badge).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Avoid => 'danger',
            self::Caution => 'warning',
        };
    }
}
