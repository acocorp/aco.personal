<?php

namespace App\Actions\Students;

use App\Models\Student;
use Illuminate\Support\Facades\Auth;

class SignIn
{
    public const PROFILES = 'student_profiles';

    /**
     * @param  list<int>  $profiles
     */
    public function handle(Student $student, array $profiles = []): void
    {
        Auth::guard('student')->login($student, remember: true);
        session()->regenerate();
        session()->put(self::PROFILES, array_values(array_unique([$student->id, ...$profiles])));

        $student->forceFill(['last_login_at' => now()])->saveQuietly();
    }
}
