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
}
