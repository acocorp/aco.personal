<?php

namespace App\Enums;

enum StudentGoal: string
{
    case LoseWeight = 'lose_weight';
    case GainMuscle = 'gain_muscle';
    case Conditioning = 'conditioning';
    case Health = 'health';
    case QualityOfLife = 'quality_of_life';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::LoseWeight => __('Lose weight'),
            self::GainMuscle => __('Gain muscle (hypertrophy)'),
            self::Conditioning => __('Conditioning'),
            self::Health => __('Health'),
            self::QualityOfLife => __('Quality of life'),
            self::Other => __('Other goals'),
        };
    }

    /**
     * @param  array<int, string>  $values
     * @return list<string>
     */
    public static function normalize(array $values): array
    {
        return array_values(array_map(
            fn (self $goal) => $goal->value,
            array_filter(self::cases(), fn (self $goal) => in_array($goal->value, $values, true)),
        ));
    }
}
