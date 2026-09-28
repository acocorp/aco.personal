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
     * Tone of the status badge (components/kronofit/badge).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Scheduled => 'info',
            self::Done => 'success',
            self::Missed => 'danger',
            self::Canceled => 'neutral',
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
