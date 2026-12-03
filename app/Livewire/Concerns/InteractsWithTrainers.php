<?php

namespace App\Livewire\Concerns;

use App\Enums\TeamRole;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

trait InteractsWithTrainers
{
    #[Computed]
    public function managesTeam(): bool
    {
        $user = Auth::user();
        $team = $user?->currentTeam;

        return $team !== null && (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }

    #[Computed]
    public function choosesTrainer(): bool
    {
        return $this->managesTeam && $this->trainers->count() > 1;
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function trainers(): Collection
    {
        return Auth::user()->currentTeam?->members()->orderBy('name')->get(['users.id', 'users.name'])
            ?? collect();
    }
}
