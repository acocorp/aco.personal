<?php

namespace App\Enums;

enum StudentStatus: string implements Toned
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Inactive => __('Inactive'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Active => Tone::Success,
            self::Inactive => Tone::Neutral,
        };
    }
}
