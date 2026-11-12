<?php

namespace App\Actions\Students;

use App\Enums\StudentGoal;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Str;

class UpdateStudent
{
    /**
     * Update a student. Reassigning to another personal requires owner or admin.
     *
     * @param  array{name: string, phone?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, personalId: int, status: string}  $data
     */
    public function handle(User $actor, Student $student, array $data): Student
    {
        $team = $student->team;
        $canAssign = $team !== null && (bool) $actor->teamRole($team)?->isAtLeast(TeamRole::Admin);

        $student->update([
            'personal_id' => $canAssign ? $data['personalId'] : $student->personal_id,
            'name' => Str::squish($data['name']),
            'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
            'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
            'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
            'goals' => StudentGoal::normalize($data['goals'] ?? []),
            'status' => $data['status'],
        ]);

        return $student;
    }
}
