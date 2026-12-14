<?php

namespace App\Enums;

enum TaskAssignTo: string
{
    case Responsible = 'responsible';
    case Member = 'member';
    case Nobody = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Responsible => __("The student's responsible"),
            self::Member => __('A team member'),
            self::Nobody => __('No one'),
        };
    }
}
