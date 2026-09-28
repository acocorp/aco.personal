<?php

namespace App\Actions\ProfileTemplates;

use Illuminate\Support\Str;

final class StudentTagName
{
    public const MAX_LENGTH = 40;

    /**
     * Tags are compared case-insensitively, so they are stored trimmed and lowercased.
     */
    public static function normalize(string $tag): string
    {
        return Str::limit(Str::lower(Str::squish($tag)), self::MAX_LENGTH, '');
    }

    /**
     * Tags typed in one field, separated by commas: normalized, blanks and repeats dropped.
     * Profiles and program templates keep their tags this way.
     *
     * @return list<string>
     */
    public static function parse(string $typed): array
    {
        return array_values(array_unique(array_filter(array_map(self::normalize(...), explode(',', $typed)))));
    }
}
