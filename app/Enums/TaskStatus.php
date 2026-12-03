<?php

namespace App\Enums;

enum TaskStatus: string implements Toned
{
    case Todo = 'todo';
    case Doing = 'doing';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Todo => __('To do'),
            self::Doing => __('Doing'),
            self::Done => __('Done'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Todo => Tone::Neutral,
            self::Doing => Tone::Info,
            self::Done => Tone::Success,
        };
    }
}
