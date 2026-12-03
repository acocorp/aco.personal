<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\User;

class RevokeHealthConsent
{
    public function handle(User $actor, Student $student): void
    {
        $student->update(['consent_at' => null]);

        activity()
            ->performedOn($student)
            ->causedBy($actor)
            ->event('consent_revoked')
            ->log('consent_revoked');
    }
}
