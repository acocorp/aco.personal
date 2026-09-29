<?php

namespace App\Tasks\Triggers;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * An active student with no phase at all, registered N days ago or more. Over once
 * they get a phase.
 */
class WithoutPhase extends Trigger
{
    public function key(): string
    {
        return 'without_phase';
    }

    public function label(): string
    {
        return __('Student without a phase');
    }

    public function summary(array $params): string
    {
        $days = $this->param($params, 'days');

        return $days === 0
            ? __('Student has no phase yet')
            : trans_choice('Student has no phase :count day after registering|Student has no phase :count days after registering', $days);
    }

    public function params(): array
    {
        return ['days' => ['label' => __('Days after registering'), 'default' => 0, 'min' => 0, 'max' => 90]];
    }

    public function defaultTitle(): string
    {
        return __('Create a phase for {aluno}');
    }

    public function defaultDescription(): string
    {
        return __('{aluno} has no phase yet. Create one or apply a schedule.');
    }

    public function matches(int $teamId, array $params, ?int $studentId, CarbonInterface $now): Collection
    {
        return $this->students($teamId, $studentId)
            ->where('s.created_at', '<=', $now->copy()->subDays($this->param($params, 'days')))
            ->whereNotExists(fn ($programs) => $programs->selectRaw('1')->from('programs as p')->whereColumn('p.student_id', 's.id'))
            ->get(['s.id', 's.name', 's.personal_id'])
            ->mapWithKeys(fn (object $row) => ['student:'.$row->id => new TriggerMatch(
                key: 'student:'.$row->id,
                studentId: (int) $row->id,
                personalId: $row->personal_id !== null ? (int) $row->personal_id : null,
                values: ['aluno' => $row->name],
            )]);
    }
}
