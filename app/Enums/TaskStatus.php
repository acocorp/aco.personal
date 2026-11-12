<?php

namespace App\Enums;

/**
 * Where a task stands: the kanban's three columns, in order.
 */
enum TaskStatus: string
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

    /**
     * Tone of the status badge (components/kronofit/badge).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Todo => 'neutral',
            self::Doing => 'info',
            self::Done => 'success',
        };
    }
}
