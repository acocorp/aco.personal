<?php

namespace App\Enums;

enum AppointmentStatus: string implements Toned
{
    case Scheduled = 'scheduled';
    case Done = 'done';
    case Missed = 'missed';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Scheduled'),
            self::Done => __('Done'),
            self::Missed => __('Missed'),
            self::Canceled => __('Canceled'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Scheduled => Tone::Info,
            self::Done => Tone::Success,
            self::Missed => Tone::Danger,
            self::Canceled => Tone::Neutral,
        };
    }

    public function occupiesSlot(): bool
    {
        return $this !== self::Canceled;
    }
}
