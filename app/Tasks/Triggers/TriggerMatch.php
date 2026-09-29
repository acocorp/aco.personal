<?php

namespace App\Tasks\Triggers;

/**
 * One subject a rule meets right now: a phase, a student, a workout or a session,
 * with what the task will be about and the words for its title placeholders.
 */
final readonly class TriggerMatch
{
    /**
     * @param  array<string, string>  $values  placeholder => text, e.g. ['aluno' => 'João Silva']
     */
    public function __construct(
        public string $key,
        public int $studentId,
        public ?int $personalId,
        public ?int $programId = null,
        public ?int $workoutId = null,
        public array $values = [],
    ) {
        //
    }
}
