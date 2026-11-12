<?php

namespace App\Actions\Students;

use App\Actions\ProfileTemplates\ApplyProfileTemplate;
use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\ProfileTemplate;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateStudent
{
    public function __construct(private ApplyProfileTemplate $applyProfileTemplate) {}

    /**
     * Create a student in the actor's current team, with an optional starting profile.
     *
     * Only owners and admins may assign the student to another personal;
     * everyone else always creates students for themselves. Consent for health
     * information is not asked here: it is recorded where health information
     * comes in (RecordHealthConsent), or by the student on the sign-up link
     * (InviteStudent creates them Invited).
     *
     * @param  array{name: string, phone?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, personalId: int, templateId?: ?int}  $data
     */
    public function handle(User $actor, array $data, StudentStatus $status = StudentStatus::Active): Student
    {
        $team = $actor->currentTeam;
        $canAssign = $team !== null && (bool) $actor->teamRole($team)?->isAtLeast(TeamRole::Admin);

        return DB::transaction(function () use ($actor, $data, $canAssign, $status) {
            $student = Student::create([
                'personal_id' => $canAssign ? $data['personalId'] : $actor->id,
                'name' => Str::squish($data['name']),
                'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
                'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
                'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
                'goals' => StudentGoal::normalize($data['goals'] ?? []),
                'status' => $status,
            ]);

            if (filled($data['templateId'] ?? null)) {
                $this->applyProfileTemplate->handle($student, ProfileTemplate::findOrFail($data['templateId']));
            }

            return $student;
        });
    }
}
