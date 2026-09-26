<?php

namespace App\Enums;

/**
 * Equipment as personals group it, over the gym API equipment types.
 * Values are the URL form (?equipamento=livre).
 */
enum EquipmentFilter: string
{
    case Free = 'livre';
    case Machine = 'maquina';
    case Cable = 'cabo';
    case Bodyweight = 'peso-corporal';
    case Band = 'elastico';
    case Other = 'outros';

    public function label(): string
    {
        return match ($this) {
            self::Free => __('Free weights'),
            self::Machine => __('Machine'),
            self::Cable => __('Cable'),
            self::Bodyweight => __('Bodyweight'),
            self::Band => __('Resistance band'),
            self::Other => __('Other equipment'),
        };
    }

    /**
     * Gym API equipment types in this group. Barbells count as free weights.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return match ($this) {
            self::Free => ['livre', 'barra'],
            self::Machine => ['maquina'],
            self::Cable => ['cabo'],
            self::Bodyweight => ['peso_corporal'],
            self::Band => ['elastico'],
            self::Other => ['acessorio', 'outro'],
        };
    }
}
