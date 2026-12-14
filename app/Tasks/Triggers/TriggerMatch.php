<?php

namespace App\Tasks\Triggers;

final readonly class TriggerMatch
{
    /**
     * @param  array<string, string>  $values
     */
    public function __construct(
        public string $key,
        public int $studentId,
        public ?int $responsibleId,
        public ?int $programId = null,
        public ?int $workoutId = null,
        public array $values = [],
    ) {}
}
