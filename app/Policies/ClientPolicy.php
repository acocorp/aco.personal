<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Client;
use App\Models\User;

class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function view(User $user, Client $client): bool
    {
        return $this->canAccess($user, $client);
    }

    public function create(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function update(User $user, Client $client): bool
    {
        return $this->canAccess($user, $client);
    }

    public function delete(User $user, Client $client): bool
    {
        return $this->canAccess($user, $client);
    }

    public function recordHealth(User $user, Client $client): bool
    {
        return $client->consent_at !== null && $this->canAccess($user, $client);
    }

    private function canAccess(User $user, Client $client): bool
    {
        $team = $client->team;

        if ($team === null || ! $user->belongsToTeam($team)) {
            return false;
        }

        return $client->responsible_id === $user->id
            || $user->hasTeamPermission($team, TeamPermission::ManageClients);
    }
}
