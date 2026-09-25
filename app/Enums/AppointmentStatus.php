<?php

namespace App\Enums;

enum AppointmentStatus: string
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

    /**
     * Whether the slot still takes the personal's time (for overlap warnings).
     */
    public function occupiesSlot(): bool
    {
        return $this !== self::Canceled;
    }
}
