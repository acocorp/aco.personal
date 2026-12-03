<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function view(User $user, Student $student): bool
    {
        return $this->canAccess($user, $student);
    }

    public function create(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function update(User $user, Student $student): bool
    {
        return $this->canAccess($user, $student);
    }

    public function delete(User $user, Student $student): bool
    {
        return $this->canAccess($user, $student);
    }

    public function recordHealth(User $user, Student $student): bool
    {
        return $student->consent_at !== null && $this->canAccess($user, $student);
    }

    private function canAccess(User $user, Student $student): bool
    {
        $team = $student->team;

        if ($team === null || ! $user->belongsToTeam($team)) {
            return false;
        }

        if ($student->trainer_id === $user->id) {
            return true;
        }

        return (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }
}
