<?php

namespace App\Actions\Sessions;

final class ParseLoad
{
    public static function kilograms(?string $load): ?float
    {
        if ($load === null || ! preg_match('/^\s*(\d{1,4}(?:[.,]\d{1,2})?)\s*(?:kg|kgs|quilos?)?\s*$/i', $load, $match)) {
            return null;
        }

        return (float) str_replace(',', '.', $match[1]);
    }
}
