<?php

namespace App\Data;

use App\Enums\AgendaLayer;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use Carbon\CarbonInterface;

/**
 * One entry of the agenda: a session (timed) or a day marker, like a phase
 * starting or ending or a student joining. The view builds links from the models.
 */
readonly class AgendaEvent
{
    public function __construct(
        public AgendaLayer $layer,
        public string $key,
        public CarbonInterface $day,
        public string $title,
        public ?CarbonInterface $startsAt = null,
        public ?CarbonInterface $endsAt = null,
        public ?Appointment $appointment = null,
        public ?Program $program = null,
        public ?Student $student = null,
        /** A phase end whose phase still needs renewing. */
        public bool $attention = false,
    ) {
        //
    }

    public function isTimed(): bool
    {
        return $this->startsAt !== null;
    }
}
