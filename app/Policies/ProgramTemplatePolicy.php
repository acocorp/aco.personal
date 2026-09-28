<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\ProgramTemplate;
use App\Models\User;

class ProgramTemplatePolicy
{
    /**
     * The library is the team's: every member browses it, adds to it and applies
     * templates to their students. Its author and the owners and admins edit,
     * share and delete a template.
     */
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

    /**
     * Public links expose the template outside the team, so they follow edit rights.
     */
    public function share(User $user, ProgramTemplate $template): bool
    {
        return $this->update($user, $template);
    }
}
