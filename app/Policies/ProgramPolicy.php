<?php

namespace App\Policies;

use App\Models\Program;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ProgramPolicy
{
    /**
     * A program belongs to its student: whoever can see or edit the student can do the same here.
     */
    public function view(User $user, Program $program): bool
    {
        return $program->student !== null && Gate::forUser($user)->allows('view', $program->student);
    }

    public function update(User $user, Program $program): bool
    {
        return $program->student !== null && Gate::forUser($user)->allows('update', $program->student);
    }

    public function delete(User $user, Program $program): bool
    {
        return $this->update($user, $program);
    }
}
