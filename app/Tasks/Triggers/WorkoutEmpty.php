<?php

namespace App\Tasks\Triggers;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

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

    public function matches(int $teamId, array $params, ?int $clientId, CarbonInterface $now): Collection
    {
        return $this->clients($teamId, $clientId)
            ->join('programs as p', 'p.client_id', '=', 's.id')
            ->join('workouts as w', 'w.program_id', '=', 'p.id')
            ->where('p.ends_on', '>=', $now->toDateString())
            ->whereNotExists(fn ($items) => $items->selectRaw('1')->from('workout_items as i')->whereColumn('i.workout_id', 'w.id'))
            ->get(['w.id', 'w.name as workout_name', 'w.label', 'p.id as program_id', 'p.name as program_name', 's.id as client_id', 's.name as client_name', 's.responsible_id'])
            ->mapWithKeys(fn (object $row) => ['workout:'.$row->id => new TriggerMatch(
                key: 'workout:'.$row->id,
                clientId: (int) $row->client_id,
                responsibleId: $row->responsible_id !== null ? (int) $row->responsible_id : null,
                programId: (int) $row->program_id,
                workoutId: (int) $row->id,
                values: [
                    'aluno' => $row->client_name,
                    'fase' => $row->program_name,
                    'treino' => $row->workout_name ?: __('Workout :label', ['label' => $row->label]),
                ],
            )]);
    }
}
