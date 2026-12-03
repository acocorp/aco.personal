<?php

namespace App\Enums;

enum SessionStatus: string implements Toned
{
    case Done = 'done';
    case Partial = 'partial';
    case Skipped = 'skipped';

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

    public function tone(): Tone
    {
        return match ($this) {
            self::Done => Tone::Success,
            self::Partial => Tone::Warning,
            self::Skipped => Tone::Danger,
        };
    }
}
