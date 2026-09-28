<?php

namespace App\Enums;

enum ProgramStatus: string
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Expiring = 'expiring';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            // Own keys: "Scheduled" and "Active" also label appointments and students.
            self::Scheduled => __('Upcoming'),
            self::Active => __('Ongoing'),
            self::Expiring => __('Expiring'),
            self::Expired => __('Expired'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'sky',
            self::Active => 'lime',
            self::Expiring => 'amber',
            self::Expired => 'zinc',
        };
    }
}
