<?php

namespace App\Enums;

enum Feeling: string implements Toned
{
    case Light = 'light';
    case Right = 'right';
    case Heavy = 'heavy';
    case Pain = 'pain';

    public function label(): string
    {
        return match ($this) {
            self::Light => __('Light'),
            self::Right => __('Just right'),
            self::Heavy => __('Heavy'),
            self::Pain => __('It hurt'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Light => Tone::Neutral,
            self::Right => Tone::Success,
            self::Heavy => Tone::Warning,
            self::Pain => Tone::Danger,
        };
    }

    public function level(): int
    {
        return match ($this) {
            self::Light => 1,
            self::Right => 2,
            self::Heavy => 4,
            self::Pain => 0,
        };
    }
}
