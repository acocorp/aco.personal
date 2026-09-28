<?php

namespace App\Data;

use App\Enums\AttentionLevel;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Workout;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * One entry of "Needs you" on the student's follow-up. kind says what happened;
 * the view writes the sentence and the actions for it.
 */
readonly class AttentionItem
{
    public const ATTENDANCE = 'attendance';

    public const PHASE_EXPIRED = 'phase-expired';

    public const WORKOUT_EMPTY = 'workout-empty';

    public const WITHOUT_PHASE = 'without-phase';

    public const PHASE_EXPIRING = 'phase-expiring';

    public const ABSENT = 'absent';

    public const WORKOUT_EMPTY_UPCOMING = 'workout-empty-upcoming';

    public const FIRST_STEPS = 'first-steps';

    /**
     * @param  Collection<int, Appointment>|null  $appointments  sessions without attendance, oldest first
     * @param  array<string, bool>  $steps  first steps: phase, session, health => done
     */
    public function __construct(
        public string $kind,
        public AttentionLevel $level,
        public string $key,
        public ?Collection $appointments = null,
        public ?Program $program = null,
        public ?Workout $workout = null,
        public ?CarbonInterface $since = null,
        public array $steps = [],
    ) {
        //
    }

    /**
     * How many things the entry stands for: each session without attendance counts.
     */
    public function size(): int
    {
        return $this->appointments?->count() ?? 1;
    }
}
