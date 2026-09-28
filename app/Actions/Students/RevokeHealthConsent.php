<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\User;

class RevokeHealthConsent
{
    /**
     * Withdraw the consent: no new health information can be recorded until it is
     * given again. What was already recorded stays, for the personal to review and
     * remove; whether it must be erased on withdrawal is still a legal decision.
     */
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
