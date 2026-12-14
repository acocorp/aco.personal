<?php

namespace App\Tasks\Triggers;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class WithoutPhase extends Trigger
{
    public function key(): string
    {
        return 'without_phase';
    }

    public function label(): string
    {
        return __('Client without a phase');
    }

    public function summary(array $params): string
    {
        $days = $this->param($params, 'days');

        return $days === 0
            ? __('Client has no phase yet')
            : trans_choice('Client has no phase :count day after registering|Client has no phase :count days after registering', $days);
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

    public function matches(int $teamId, array $params, ?int $clientId, CarbonInterface $now): Collection
    {
        return $this->clients($teamId, $clientId)
            ->where('s.created_at', '<=', $now->copy()->subDays($this->param($params, 'days')))
            ->whereNotExists(fn ($programs) => $programs->selectRaw('1')->from('programs as p')->whereColumn('p.client_id', 's.id'))
            ->get(['s.id', 's.name', 's.responsible_id'])
            ->mapWithKeys(fn (object $row) => ['client:'.$row->id => new TriggerMatch(
                key: 'client:'.$row->id,
                clientId: (int) $row->id,
                responsibleId: $row->responsible_id !== null ? (int) $row->responsible_id : null,
                values: ['aluno' => $row->name],
            )]);
    }
}
