<?php

namespace App\Policies;

use App\Models\Program;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ProgramPolicy
{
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
