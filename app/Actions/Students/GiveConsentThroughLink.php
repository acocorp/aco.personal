<?php

namespace App\Actions\Students;

use App\Models\Scopes\TeamScope;
use App\Models\ShareLink;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

class GiveConsentThroughLink
{
    public function __construct(private RecordHealthConsent $recordHealthConsent) {}

    public static function studentFor(string $token): ?Student
    {
        $link = ShareLink::findActive($token);

        return $link === null ? null : self::studentOf($link);
    }

    public function handle(string $token): ?Student
    {
        return DB::transaction(function () use ($token) {
            $link = ShareLink::query()
                ->withoutGlobalScope(TeamScope::class)
                ->where('token_hash', ShareLink::hashToken($token))
                ->active()
                ->lockForUpdate()
                ->first();
            $student = $link === null ? null : self::studentOf($link);

            if ($link === null || $student === null) {
                return null;
            }

            $link->update(['expires_at' => now()]);

            if ($student->consent_at === null) {
                $this->recordHealthConsent->handle(null, $student, throughLink: true);
            }

            return $student;
        });
    }

    private static function studentOf(ShareLink $link): ?Student
    {
        if ($link->shareable_type !== (new Student)->getMorphClass()) {
            return null;
        }

        return Student::query()
            ->withoutGlobalScope(TeamScope::class)
            ->whereKey($link->shareable_id)
            ->where('team_id', $link->team_id)
            ->first();
    }
}
