<?php

namespace App\Enums;

/**
 * Who an automation gives its tasks to.
 */
enum TaskAssignTo: string
{
    case Personal = 'personal';
    case Member = 'member';
    case Nobody = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Personal => __("The student's personal"),
            self::Member => __('A team member'),
            self::Nobody => __('No one'),
        };
    }
}
