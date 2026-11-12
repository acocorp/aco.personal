<?php

namespace App\Actions\Students;

use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class InviteStudent
{
    public function __construct(private CreateStudent $createStudent, private CreateSignupLink $createSignupLink) {}

    /**
     * Create the student as Invited, with what the personal already typed, and the
     * link they send so the student fills in the rest: details, health and consent.
     *
     * @param  array{name: string, phone?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, personalId: int, templateId?: ?int}  $data
     */
    public function handle(User $actor, array $data): Student
    {
        return DB::transaction(function () use ($actor, $data) {
            $student = $this->createStudent->handle($actor, $data, StudentStatus::Invited);
            $this->createSignupLink->handle($student, $actor);

            return $student;
        });
    }
}
