<?php

namespace App\Console\Commands;

use App\Actions\Tasks\ReconcileTaskRules;
use App\Models\Scopes\TeamScope;
use App\Models\TaskRule;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tasks:reconcile {--team= : Only this team id}')]
#[Description("Open and close the teams' automated tasks to match the data")]
class ReconcileTasks extends Command
{
    public function handle(ReconcileTaskRules $reconcile): int
    {
        $teams = TaskRule::query()->withoutGlobalScope(TeamScope::class)
            ->where('enabled', true)
            ->when($this->option('team'), fn ($query, $team) => $query->where('team_id', (int) $team))
            ->distinct()
            ->pluck('team_id');

        $opened = $closed = 0;

        foreach ($teams as $teamId) {
            $counts = $reconcile->handle((int) $teamId);
            $opened += $counts['opened'];
            $closed += $counts['closed'];
        }

        $this->info("{$teams->count()} team(s): {$opened} task(s) opened, {$closed} closed.");

        return self::SUCCESS;
    }
}
