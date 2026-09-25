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

    public function color(): string
    {
        return match ($this) {
            self::Avoid => 'red',
            self::Caution => 'amber',
        };
    }
}
