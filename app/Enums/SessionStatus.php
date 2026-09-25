<?php

namespace App\Enums;

enum SessionStatus: string
{
    case Done = 'done';
    case Partial = 'partial';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Done => __('Done'),
            self::Partial => __('Partial'),
            self::Skipped => __('Skipped'),
        };
    }
}
