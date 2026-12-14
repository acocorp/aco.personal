<?php

namespace App\Actions\Agenda;

use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FindPhasesToRenew
{
    /**
     * @return Collection<int, Program>
     */
    public function handle(User $user, ?int $trainerId = null): Collection
    {
        return $this->query($user, $trainerId)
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
    private function query(User $user, ?int $trainerId = null): Builder
    {
        return Program::query()
            ->needsRenewal()
            ->whereHas('student', fn (Builder $student) => $student
                ->visibleTo($user)
                ->when($trainerId, fn (Builder $query) => $query->where('responsible_id', $trainerId)));
    }
}
