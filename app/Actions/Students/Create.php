<?php

namespace App\Actions\Students;

use App\Actions\ProfileTemplates\Apply;
use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Enums\TeamPermission;
use App\Models\ProfileTemplate;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Create
{
    public function __construct(private Apply $applyProfileTemplate, private RecordHealthConsent $recordHealthConsent) {}

    /**
     * @param  array{name: string, phone?: ?string, whatsapp?: bool, email?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, responsibleId: ?int, templateId?: ?int}  $data
     */
    public function handle(User $actor, array $data, StudentStatus $status = StudentStatus::Active): Student
    {
        $team = $actor->currentTeam;
        $canAssign = $team !== null && $actor->hasTeamPermission($team, TeamPermission::ManageStudents);

        return DB::transaction(function () use ($actor, $data, $canAssign, $status) {
            $student = Student::create([
                'responsible_id' => $canAssign ? $data['responsibleId'] : $actor->id,
                'name' => Str::squish($data['name']),
                'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
                'whatsapp' => $data['whatsapp'] ?? true,
                'email' => blank($data['email'] ?? null) ? null : $data['email'],
                'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
                'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
                'goals' => StudentGoal::normalize($data['goals'] ?? []),
                'status' => $status,
            ]);

            if (filled($data['templateId'] ?? null)) {
                $this->applyProfileTemplate->handle($student, ProfileTemplate::findOrFail($data['templateId']));
            }

            if ($status === StudentStatus::Active) {
                $this->recordHealthConsent->handle($actor, $student);
            }

            return $student;
        });
    }
}
