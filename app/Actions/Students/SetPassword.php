<?php

namespace App\Actions\Students;

use App\Enums\StudentStatus;
use App\Models\Scopes\TeamScope;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class SetPassword
{
    public static function studentFor(string $ulid, #[\SensitiveParameter] string $token): ?Student
    {
        $student = Student::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where('ulid', $ulid)
            ->where('status', StudentStatus::Active)
            ->whereHas('team')
            ->first();

        return $student !== null && Password::broker('students')->tokenExists($student, $token) ? $student : null;
    }

    public function handle(string $ulid, #[\SensitiveParameter] string $token, string $phone, #[\SensitiveParameter] string $password): ?Student
    {
        return DB::transaction(function () use ($ulid, $token, $phone, $password) {
            $student = self::studentFor($ulid, $token);

            if ($student === null) {
                return null;
            }

            Password::broker('students')->deleteToken($student);

            $student->phone = $phone;
            $student->password = $password;
            $student->save();

            return $student;
        });
    }
}
