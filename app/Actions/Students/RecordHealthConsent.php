<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\User;

class RecordHealthConsent
{
    /**
     * Bump when a consent text changes (the personal's dialog, or the student's on the
     * sign-up link, told apart by at_signup), so each record says which one was agreed to.
     */
    public const TERMS_VERSION = 1;

    /**
     * Record that the student (or their legal guardian, when a minor) agreed to have
     * health information stored. Asked where health information comes in: by the
     * personal on the profile, or by the student themselves on the sign-up link
     * (no actor, and the guardian names themselves when the student is a minor).
     * Who and when go to the student's history; the history holds no health details.
     */
    public function handle(?User $actor, Student $student, ?string $guardianName = null): void
    {
        $student->update(['consent_at' => now()]);

        activity()
            ->performedOn($student)
            ->causedBy($actor)
            ->event('consent_recorded')
            ->withProperties(array_filter([
                'by_guardian' => $student->isMinor(),
                'guardian_name' => $guardianName,
                'at_signup' => $actor === null,
                'terms_version' => self::TERMS_VERSION,
            ], fn ($value) => $value !== null))
            ->log('consent_recorded');
    }
}
