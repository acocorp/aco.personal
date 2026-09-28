<?php

namespace App\Enums;

/**
 * What the agenda can show, each turned on or off like a calendar in Google Calendar.
 * Values are the URL form (?mostrar[]=fim-de-fase).
 */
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
