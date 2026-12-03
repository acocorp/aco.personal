<?php

namespace App\Enums;

enum RestrictionSeverity: string implements Toned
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

    public function tone(): Tone
    {
        return match ($this) {
            self::Avoid => Tone::Danger,
            self::Caution => Tone::Warning,
        };
    }
}
