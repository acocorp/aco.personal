<?php

namespace App\Actions\Students;

use App\Enums\StudentStatus;
use App\Models\Student;
use Illuminate\Support\Facades\Password;
use InvalidArgumentException;

class AccessLink
{
    public function handle(Student $student): string
    {
        if ($student->status !== StudentStatus::Active) {
            throw new InvalidArgumentException('Only an active student gets an access link.');
        }

        $token = Password::broker('students')->createToken($student);

        return route('student.access', ['student' => $student->ulid, 'token' => $token]);
    }
}
