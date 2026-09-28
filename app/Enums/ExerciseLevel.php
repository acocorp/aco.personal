<?php

namespace App\Enums;

/**
 * Difficulty level, as the gym API tags it. Many catalog exercises are untagged.
 */
enum ExerciseLevel: string
{
    case Beginner = 'iniciante';
    case Intermediate = 'intermediario';
    case Advanced = 'avancado';

    public function label(): string
    {
        return match ($this) {
            self::Beginner => __('Beginner'),
            self::Intermediate => __('Intermediate'),
            self::Advanced => __('Advanced'),
        };
    }
}
