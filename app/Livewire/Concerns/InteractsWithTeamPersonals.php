<?php

namespace App\Livewire\Concerns;

use App\Enums\TeamRole;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

trait InteractsWithTeamPersonals
{
    /**
     * Whether the current user can see and assign students of other personals.
     */
    #[Computed]
    public function managesTeam(): bool
    {
        $user = Auth::user();
        $team = $user?->currentTeam;

        return $team !== null && (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }

    /**
     * Members of the current team a student can be assigned to.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function personals(): Collection
    {
        return Auth::user()->currentTeam?->members()->orderBy('name')->get(['users.id', 'users.name'])
            ?? collect();
    }
}
