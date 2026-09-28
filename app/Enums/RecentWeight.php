<?php

namespace App\Enums;

/**
 * How much an event matters in the student's recent history. The short
 * "Recent" list keeps highlight and normal events; discreet ones only fill it.
 */
enum RecentWeight: string
{
    case Highlight = 'highlight';
    case Normal = 'normal';
    case Discreet = 'discreet';
}
