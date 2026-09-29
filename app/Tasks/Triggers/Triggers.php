<?php

namespace App\Tasks\Triggers;

/**
 * The automations the system offers. A new one is a Trigger class listed here.
 */
class Triggers
{
    /**
     * @return array<string, Trigger>
     */
    public static function all(): array
    {
        return collect([
            new PhaseEnding,
            new WithoutPhase,
            new Absent,
            new WorkoutEmpty,
            new AttendancePending,
        ])->keyBy(fn (Trigger $trigger) => $trigger->key())->all();
    }

    public static function find(string $key): ?Trigger
    {
        return self::all()[$key] ?? null;
    }
}
