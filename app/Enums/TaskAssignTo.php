<?php

namespace App\Enums;

enum TaskAssignTo: string
{
    case Trainer = 'trainer';
    case Member = 'member';
    case Nobody = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Trainer => __("The student's trainer"),
            self::Member => __('A team member'),
            self::Nobody => __('No one'),
        };
    }
}
