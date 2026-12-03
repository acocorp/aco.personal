<?php

namespace App\Data;

use App\Enums\AgendaLayer;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use Carbon\CarbonInterface;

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
        public bool $attention = false,
    ) {}

    public function isTimed(): bool
    {
        return $this->startsAt !== null;
    }
}
