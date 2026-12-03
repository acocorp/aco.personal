<?php

namespace App\Enums;

enum ExerciseMechanic: string
{
    case Compound = 'composto';
    case Isolation = 'isolamento';

    public function label(): string
    {
        return match ($this) {
            self::Compound => __('Compound'),
            self::Isolation => __('Isolation'),
        };
    }
}
