<?php

namespace App\Actions\Agenda;

use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FindPhasesToRenew
{
    /**
     * Phases the user should renew, most overdue first: those of students the
     * user can see (owners and admins: the whole team, or one personal's).
     *
     * @return Collection<int, Program>
     */
    public function handle(User $user, ?int $personalId = null): Collection
    {
        return $this->query($user, $personalId)
            // Whole student and team: the policy behind "renew" reads both.
            ->with('student.team')
            ->orderBy('ends_on')
            ->get();
    }

    public function count(User $user): int
    {
        return $this->query($user)->count();
    }

    /**
     * @return Builder<Program>
     */
    private function query(User $user, ?int $personalId = null): Builder
    {
        return Program::query()
            ->needsRenewal()
            ->whereHas('student', fn (Builder $student) => $student
                ->visibleTo($user)
                ->when($personalId, fn (Builder $query) => $query->where('personal_id', $personalId)));
    }
}
