<?php

namespace App\Enums;

enum SessionDifficulty: int
{
    case VeryEasy = 1;
    case Easy = 2;
    case Moderate = 3;
    case Hard = 4;
    case VeryHard = 5;

    public function label(): string
    {
        return match ($this) {
            self::VeryEasy => __('Very easy'),
            self::Easy => __('Easy'),
            self::Moderate => __('Moderate'),
            self::Hard => __('Hard'),
            self::VeryHard => __('Very hard'),
        };
    }
}
