<?php

namespace App\Enums;

enum AgendaLayer: string
{
    case Sessions = 'atendimentos';
    case PhaseStarts = 'inicio-de-fase';
    case PhaseEnds = 'fim-de-fase';
    case NewStudents = 'entrada-de-aluno';

    public function label(): string
    {
        return match ($this) {
            self::Sessions => __('Sessions'),
            self::PhaseStarts => __('Phase starts'),
            self::PhaseEnds => __('Phase ends'),
            self::NewStudents => __('New students'),
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
