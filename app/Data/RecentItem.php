<?php

namespace App\Data;

use App\Enums\RecentWeight;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\WorkoutSession;
use Carbon\CarbonInterface;

/**
 * One event of the student's recent history, already written for the page:
 * a type, a main line, its context and an optional quote (feedback, a note).
 */
readonly class RecentItem
{
    public const SESSION = 'session';

    public const APPOINTMENT = 'appointment';

    public const NOTE = 'note';

    public const HEALTH = 'health';

    public const PHASE = 'phase';

    public const CHANGE = 'change';

    public function __construct(
        public string $kind,
        public RecentWeight $weight,
        public CarbonInterface $at,
        public string $key,
        public string $title,
        public ?string $context = null,
        public ?string $quote = null,
        public ?string $author = null,
        public ?WorkoutSession $session = null,
        public ?Appointment $appointment = null,
        public ?Program $program = null,
    ) {
        //
    }
}
