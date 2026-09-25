<?php

namespace App\Actions\Students;

use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\User;

class CreateStudent
{
    /**
     * Create a student in the actor's current team.
     *
     * Only owners and admins may assign the student to another personal;
     * everyone else always creates students for themselves.
     *
     * @param  array{name: string, phone?: ?string, birthDate?: ?string, goal?: ?string, personalId: int}  $data
     */
    public function handle(User $actor, array $data): Student
    {
        $team = $actor->currentTeam;
        $canAssign = $team !== null && (bool) $actor->teamRole($team)?->isAtLeast(TeamRole::Admin);

        return Student::create([
            'personal_id' => $canAssign ? $data['personalId'] : $actor->id,
            'name' => $data['name'],
            'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
            'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
            'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
            'status' => StudentStatus::Active,
            'consent_at' => now(),
        ]);
    }
}
