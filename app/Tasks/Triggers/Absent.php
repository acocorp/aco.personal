<?php

namespace App\Tasks\Triggers;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A student who trained before has no workout logged for N days. Over once one is
 * logged.
 */
class Absent extends Trigger
{
    public function key(): string
    {
        return 'absent';
    }

    public function label(): string
    {
        return __('Student absent');
    }

    public function summary(array $params): string
    {
        return trans_choice('No workout logged for :count day|No workout logged for :count days', $this->param($params, 'days'));
    }

    public function params(): array
    {
        return ['days' => ['label' => __('Days without training'), 'default' => 14, 'min' => 1, 'max' => 180]];
    }

    public function placeholders(): array
    {
        return ['aluno', 'data'];
    }

    public function defaultTitle(): string
    {
        return __('Contact {aluno}');
    }

    public function defaultDescription(): string
    {
        return __('{aluno} has not trained since {data}. Get in touch to see how they are.');
    }

    public function matches(int $teamId, array $params, ?int $studentId, CarbonInterface $now): Collection
    {
        $since = $now->copy()->startOfDay()->subDays($this->param($params, 'days'))->toDateString();

        return $this->students($teamId, $studentId)
            ->join('workout_sessions as w', 'w.student_id', '=', 's.id')
            ->groupBy('s.id', 's.name', 's.personal_id')
            ->havingRaw('max(w.performed_on) <= ?', [$since])
            ->get(['s.id', 's.name', 's.personal_id', DB::raw('max(w.performed_on) as last_on')])
            ->mapWithKeys(fn (object $row) => ['student:'.$row->id => new TriggerMatch(
                key: 'student:'.$row->id,
                studentId: (int) $row->id,
                personalId: $row->personal_id !== null ? (int) $row->personal_id : null,
                values: ['aluno' => $row->name, 'data' => Date::parse($row->last_on)->format('d/m/Y')],
            )]);
    }
}
