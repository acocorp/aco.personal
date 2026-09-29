<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    /**
     * The board is the team's: every member sees every task, students' included, and
     * creates, edits, moves, completes and deletes them. This is the one place to
     * narrow it later (by role, or by who sees the student).
     */
    public function viewAny(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function view(User $user, Task $task): bool
    {
        $team = $task->team;

        return $team !== null && $user->belongsToTeam($team);
    }

    public function create(User $user): bool
    {
        return $user->current_team_id !== null;
    }

    public function update(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }
}
