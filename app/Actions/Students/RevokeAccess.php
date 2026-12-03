<?php

namespace App\Actions\Students;

use App\Models\Student;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class RevokeAccess
{
    public function handle(Student $student): void
    {
        Password::broker('students')->deleteToken($student);

        $student->forceFill(['password' => null, 'remember_token' => Str::random(60)])->saveQuietly();
    }
}
