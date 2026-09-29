<?php

namespace App\Tasks\Triggers;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A workout without exercises in a phase that is on or coming. Over once it has
 * one, or the phase ends.
 */
class WorkoutEmpty extends Trigger
{
    public function key(): string
    {
        return 'workout_empty';
    }

    public function label(): string
    {
        return __('Workout without exercises');
    }

    public function summary(array $params): string
    {
        return __('A workout of a phase on or coming has no exercises');
    }

    public function placeholders(): array
    {
        return ['aluno', 'fase', 'treino'];
    }

    public function defaultTitle(): string
    {
        return __('Complete {treino} of {aluno}');
    }

    public function defaultDescription(): string
    {
        return __('The workout {treino} of the phase {fase} has no exercises yet.');
    }

    public function matches(int $teamId, array $params, ?int $studentId, CarbonInterface $now): Collection
    {
        return $this->students($teamId, $studentId)
            ->join('programs as p', 'p.student_id', '=', 's.id')
            ->join('workouts as w', 'w.program_id', '=', 'p.id')
            ->where('p.ends_on', '>=', $now->toDateString())
            ->whereNotExists(fn ($items) => $items->selectRaw('1')->from('workout_items as i')->whereColumn('i.workout_id', 'w.id'))
            ->get(['w.id', 'w.name as workout_name', 'w.label', 'p.id as program_id', 'p.name as program_name', 's.id as student_id', 's.name as student_name', 's.personal_id'])
            ->mapWithKeys(fn (object $row) => ['workout:'.$row->id => new TriggerMatch(
                key: 'workout:'.$row->id,
                studentId: (int) $row->student_id,
                personalId: $row->personal_id !== null ? (int) $row->personal_id : null,
                programId: (int) $row->program_id,
                workoutId: (int) $row->id,
                values: [
                    'aluno' => $row->student_name,
                    'fase' => $row->program_name,
                    'treino' => $row->workout_name ?: __('Workout :label', ['label' => $row->label]),
                ],
            )]);
    }
}
