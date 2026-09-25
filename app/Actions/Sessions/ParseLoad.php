<?php

namespace App\Actions\Sessions;

final class ParseLoad
{
    /**
     * Kilograms from a free-text planned load: "20kg", "22,5 kg", "20" -> number.
     * Anything else ("RPE 8", "peso corporal", "2x10kg") is not a plain load.
     */
    public static function kilograms(?string $load): ?float
    {
        if ($load === null || ! preg_match('/^\s*(\d{1,4}(?:[.,]\d{1,2})?)\s*(?:kg|kgs|quilos?)?\s*$/i', $load, $match)) {
            return null;
        }

        return (float) str_replace(',', '.', $match[1]);
    }
}
