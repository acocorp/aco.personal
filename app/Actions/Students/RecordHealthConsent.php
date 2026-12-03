<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\User;

class RecordHealthConsent
{
    public const TERMS_VERSION = 2;

    public function handle(?User $actor, Student $student, bool $throughLink = false): void
    {
        $student->update(['consent_at' => now()]);

        activity()
            ->performedOn($student)
            ->causedBy($actor)
            ->event('consent_recorded')
            ->withProperties([
                'by_guardian' => $student->isMinor(),
                'at_signup' => $actor === null && ! $throughLink,
                'at_creation' => $actor !== null,
                'through_link' => $throughLink,
                'terms_version' => self::TERMS_VERSION,
            ])
            ->log('consent_recorded');
    }
}
