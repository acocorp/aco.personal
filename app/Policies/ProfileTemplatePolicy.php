<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\ProfileTemplate;
use App\Models\User;

class ProfileTemplatePolicy
{
    /**
     * Every member uses the team's profiles; only owners and admins manage them.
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

    public function update(User $user, ProfileTemplate $template): bool
    {
        return $this->manages($user, $template);
    }

    public function delete(User $user, ProfileTemplate $template): bool
    {
        return $this->manages($user, $template);
    }

    private function manages(User $user, ProfileTemplate $template): bool
    {
        $team = $template->team;

        return $team !== null
            && $user->belongsToTeam($team)
            && (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }
}
