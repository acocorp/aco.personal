<?php

namespace App\Enums;

enum SessionStatus: string
{
    case Done = 'done';
    case Partial = 'partial';
    case Skipped = 'skipped';

    /**
     * Status from how many planned exercises were done. A workout with no
     * exercises (a free workout) counts as done.
     */
    public static function fromCounts(int $done, int $total): self
    {
        return match (true) {
            $total === 0, $done >= $total => self::Done,
            $done === 0 => self::Skipped,
            default => self::Partial,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Done => __('Done'),
            self::Partial => __('Partial'),
            self::Skipped => __('Skipped'),
        };
    }

    /**
     * Tone of the status badge (components/kronofit/badge).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Done => 'success',
            self::Partial => 'warning',
            self::Skipped => 'danger',
        };
    }
}
