<?php

namespace App\Actions\Students;

use App\Models\ShareLink;
use App\Models\Student;
use App\Models\User;
use InvalidArgumentException;

class CreateConsentLink
{
    public function handle(Student $student, User $by): ShareLink
    {
        if ($student->consent_at !== null) {
            throw new InvalidArgumentException('The student already gave the consent.');
        }

        $active = $student->consentLinks()->active()->latest('id')->first();

        if ($active !== null) {
            return $active;
        }

        $token = ShareLink::newToken();

        return $student->consentLinks()->create([
            'team_id' => $student->team_id,
            'token_hash' => ShareLink::hashToken($token),
            'token' => $token,
            'created_by' => $by->id,
            'expires_at' => now()->addDays(ShareLink::CONSENT_LIFETIME_DAYS),
        ]);
    }
}
