<?php

namespace App\Enums;

enum ProgramStatus: string implements Toned
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Expiring = 'expiring';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Upcoming'),
            self::Active => __('Ongoing'),
            self::Expiring => __('Expiring'),
            self::Expired => __('Expired'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Scheduled => Tone::Info,
            self::Active => Tone::Success,
            self::Expiring => Tone::Warning,
            self::Expired => Tone::Neutral,
        };
    }
}
