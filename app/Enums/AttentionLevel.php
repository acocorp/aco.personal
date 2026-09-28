<?php

namespace App\Enums;

/**
 * How much a signal of "Needs you" asks of the personal. Plain information is
 * not a level: it stays in "Now" or "What I need to know" and never queues up.
 */
enum AttentionLevel: string
{
    /** Something is wrong or blocks the work until it is resolved. */
    case Action = 'action';

    /** Worth a look, without interrupting. */
    case Attention = 'attention';
}
