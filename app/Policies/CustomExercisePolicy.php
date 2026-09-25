<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\CustomExercise;
use App\Models\User;

class CustomExercisePolicy
{
    /**
     * Any member adds exercises to the team library; owners and admins curate it.
     */
    public function create(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function update(User $user, CustomExercise $exercise): bool
    {
        return $this->curates($user, $exercise);
    }

    public function delete(User $user, CustomExercise $exercise): bool
    {
        return $this->curates($user, $exercise);
    }

    private function curates(User $user, CustomExercise $exercise): bool
    {
        $team = $exercise->team;

        return $team !== null
            && $user->belongsToTeam($team)
            && (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }
}
