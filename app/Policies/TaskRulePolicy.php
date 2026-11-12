<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\TaskRule;
use App\Models\User;

class TaskRulePolicy
{
    /**
     * Every member sees the team's automations; a rule fills everyone's board, so
     * only owners and admins create, change and delete them.
     */
    public function viewAny(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function create(User $user): bool
    {
        $team = $user->currentTeam;

        return $team !== null && (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }

    public function update(User $user, TaskRule $rule): bool
    {
        $team = $rule->team;

        return $team !== null && $user->belongsToTeam($team) && (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }

    public function delete(User $user, TaskRule $rule): bool
    {
        return $this->update($user, $rule);
    }
}
