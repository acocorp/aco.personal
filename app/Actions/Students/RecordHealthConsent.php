<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\User;

class RecordHealthConsent
{
    /** Bump when the consent text shown to the personal changes, so each record says which one was agreed to. */
    public const TERMS_VERSION = 1;

    /**
     * Record that the student (or their legal guardian, when a minor) agreed to have
     * health information stored. Asked where health information comes in, not at sign-up.
     * Who and when go to the student's history; the history holds no health details.
     */
    public function handle(User $actor, Student $student): void
    {
        $student->update(['consent_at' => now()]);

        activity()
            ->performedOn($student)
            ->causedBy($actor)
            ->event('consent_recorded')
            ->withProperties([
                'by_guardian' => $student->isMinor(),
                'terms_version' => self::TERMS_VERSION,
            ])
            ->log('consent_recorded');
    }
}
