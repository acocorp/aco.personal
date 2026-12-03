<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\ProgramTemplate;
use App\Models\User;

class ProgramTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function view(User $user, ProgramTemplate $template): bool
    {
        $team = $template->team;

        return $team !== null && $user->belongsToTeam($team);
    }

    public function create(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function update(User $user, ProgramTemplate $template): bool
    {
        $team = $template->team;

        if ($team === null || ! $user->belongsToTeam($team)) {
            return false;
        }

        return $template->user_id === $user->id || (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }

    public function delete(User $user, ProgramTemplate $template): bool
    {
        return $this->update($user, $template);
    }

    public function share(User $user, ProgramTemplate $template): bool
    {
        return $this->update($user, $template);
    }
}
