<?php

namespace App\Enums;

/**
 * Whether an exercise works several joints or one, as the gym API tags it.
 * Many catalog exercises are untagged.
 */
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
