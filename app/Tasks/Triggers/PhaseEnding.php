<?php

namespace App\Tasks\Triggers;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/**
 * The student's latest phase ends within N days, or already ended. Over once a
 * later phase exists (cloned, applied or created).
 */
class PhaseEnding extends Trigger
{
    public function key(): string
    {
        return 'phase_ending';
    }

    public function label(): string
    {
        return __('Phase ending');
    }

    public function summary(array $params): string
    {
        return trans_choice('Phase ends within :count day, or already ended|Phase ends within :count days, or already ended', $this->param($params, 'days'));
    }

    public function params(): array
    {
        return ['days' => ['label' => __('Days before it ends'), 'default' => 7, 'min' => 0, 'max' => 60]];
    }

    public function placeholders(): array
    {
        return ['aluno', 'fase', 'data'];
    }

    public function defaultTitle(): string
    {
        return __('Clone the phase of {aluno}');
    }

    public function defaultDescription(): string
    {
        return __('The phase {fase} of {aluno} ends on {data}. Clone it or create the next one.');
    }

    public function matches(int $teamId, array $params, ?int $studentId, CarbonInterface $now): Collection
    {
        $until = $now->copy()->startOfDay()->addDays($this->param($params, 'days'))->toDateString();

        return $this->students($teamId, $studentId)
            ->join('programs as p', 'p.student_id', '=', 's.id')
            ->where('p.ends_on', '<=', $until)
            ->whereNotExists(fn ($newer) => $newer->selectRaw('1')->from('programs as n')
                ->whereColumn('n.student_id', 'p.student_id')
                ->whereColumn('n.starts_on', '>', 'p.starts_on'))
            ->get(['p.id', 'p.name', 'p.ends_on', 's.id as student_id', 's.name as student_name', 's.personal_id'])
            ->mapWithKeys(fn (object $row) => ['program:'.$row->id => new TriggerMatch(
                key: 'program:'.$row->id,
                studentId: (int) $row->student_id,
                personalId: $row->personal_id !== null ? (int) $row->personal_id : null,
                programId: (int) $row->id,
                values: ['aluno' => $row->student_name, 'fase' => $row->name, 'data' => Date::parse($row->ends_on)->format('d/m/Y')],
            )]);
    }
}
