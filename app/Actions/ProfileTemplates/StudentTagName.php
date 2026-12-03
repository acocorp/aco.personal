<?php

namespace App\Actions\ProfileTemplates;

use Illuminate\Support\Str;

final class StudentTagName
{
    public const MAX_LENGTH = 40;

    public static function normalize(string $tag): string
    {
        return Str::limit(Str::lower(Str::squish($tag)), self::MAX_LENGTH, '');
    }

    /**
     * @return list<string>
     */
    public static function parse(string $typed): array
    {
        return array_values(array_unique(array_filter(array_map(self::normalize(...), explode(',', $typed)))));
    }
}
