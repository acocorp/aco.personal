<?php

namespace App\Actions\Students;

use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Models\Scopes\TeamScope;
use App\Models\ShareLink;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompleteStudentSignup
{
    public function __construct(private RecordHealthConsent $recordHealthConsent) {}

    /**
     * The invited student behind an open sign-up link, or null for a wrong, expired
     * or already used token. Nobody is signed in on the sign-up page, so the team
     * scope is lifted here, only for the student the link points to.
     */
    public static function invitedStudent(string $token): ?Student
    {
        $link = ShareLink::findActive($token);

        return $link === null ? null : self::studentOf($link);
    }

    /** Answers to "any injury, pain or limitation?" that tell something; "no" records nothing. */
    public const INJURY_ANSWERS = ['yes', 'unsure'];

    /**
     * Save what the student filled in on their sign-up link and make them Active.
     * The link closes for good. When they said they have (or may have) an injury,
     * pain or limitation and consented, the consent is recorded as given by the
     * student (or the guardian of a minor) and the answer, with what they told,
     * goes to an encrypted note; otherwise nothing about health is kept. Returns
     * null when the link no longer opens (sent twice, or expired meanwhile).
     *
     * @param  array{name: string, phone?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, injuries?: ?string, consent: bool, guardianName?: ?string, health?: ?string}  $data
     */
    public function handle(string $token, array $data): ?Student
    {
        return DB::transaction(function () use ($token, $data) {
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

            $student->update([
                'name' => Str::squish($data['name']),
                'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
                'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
                'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
                'goals' => StudentGoal::normalize($data['goals'] ?? []),
                'status' => StudentStatus::Active,
            ]);

            $link->update(['expires_at' => now()]);

            activity()
                ->performedOn($student)
                ->event('signup_completed')
                ->log('signup_completed');

            $injuries = $data['injuries'] ?? null;

            if ($data['consent'] && in_array($injuries, self::INJURY_ANSWERS, true)) {
                $guardian = $student->isMinor() ? Str::squish((string) ($data['guardianName'] ?? '')) : '';
                $this->recordHealthConsent->handle(null, $student, $guardian !== '' ? $guardian : null);

                $answer = $injuries === 'yes' ? __('has an injury, pain or limitation') : __('not sure about an injury, pain or limitation');
                $student->notes()->create([
                    'author_id' => null,
                    'body' => filled($data['health'] ?? null)
                        ? __('Told by the student at sign-up (:answer): :text', ['answer' => $answer, 'text' => trim($data['health'])])
                        : __('Told by the student at sign-up: :answer.', ['answer' => $answer]),
                ]);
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
            ->where('status', StudentStatus::Invited)
            ->first();
    }
}
