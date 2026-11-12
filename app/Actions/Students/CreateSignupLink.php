<?php

namespace App\Actions\Students;

use App\Enums\StudentStatus;
use App\Models\ShareLink;
use App\Models\Student;
use App\Models\User;
use InvalidArgumentException;

class CreateSignupLink
{
    /**
     * The sign-up link of an invited student: the one still open, or a new one with
     * a fresh token, open for SIGNUP_LIFETIME_DAYS. Only an Invited student has one,
     * so the form behind it never edits a student the personal already signed up.
     */
    public function handle(Student $student, User $by): ShareLink
    {
        if ($student->status !== StudentStatus::Invited) {
            throw new InvalidArgumentException('Only an invited student gets a sign-up link.');
        }

        $active = $student->shareLinks()->active()->latest('id')->first();

        if ($active !== null) {
            return $active;
        }

        $token = ShareLink::newToken();

        return $student->shareLinks()->create([
            'team_id' => $student->team_id,
            'token_hash' => ShareLink::hashToken($token),
            'token' => $token,
            'created_by' => $by->id,
            'expires_at' => now()->addDays(ShareLink::SIGNUP_LIFETIME_DAYS),
        ]);
    }
}
