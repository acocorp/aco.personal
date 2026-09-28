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
     * Whether the student form offers a choice of personal: only to owners and
     * admins, and only when the team has someone besides them.
     */
    #[Computed]
    public function choosesPersonal(): bool
    {
        return $this->managesTeam && $this->personals->count() > 1;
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
