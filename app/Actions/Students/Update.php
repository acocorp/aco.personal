<?php

namespace App\Actions\Students;

use App\Enums\StudentGoal;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Str;

class Update
{
    /**
     * @param  array{name: string, phone?: ?string, whatsapp?: bool, email?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, trainerId: int, status: string}  $data
     */
    public function handle(User $actor, Student $student, array $data): Student
    {
        $team = $student->team;
        $canAssign = $team !== null && (bool) $actor->teamRole($team)?->isAtLeast(TeamRole::Admin);

        $student->update([
            'trainer_id' => $canAssign ? $data['trainerId'] : $student->trainer_id,
            'name' => Str::squish($data['name']),
            'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
            'whatsapp' => $data['whatsapp'] ?? true,
            'email' => blank($data['email'] ?? null) ? null : $data['email'],
            'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
            'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
            'goals' => StudentGoal::normalize($data['goals'] ?? []),
            'status' => $data['status'],
        ]);

        return $student;
    }
}
