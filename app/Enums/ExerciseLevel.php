<?php

namespace App\Enums;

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
