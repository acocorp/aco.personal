<?php

namespace App\Actions\Students;

use App\Enums\StudentStatus;
use App\Models\Scopes\TeamScope;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

class FindByLogin
{
    private const MAX_CANDIDATES = 10;

    /**
     * @return Collection<int, Student>
     */
    public function handle(string $phone, #[\SensitiveParameter] string $password): Collection
    {
        $digits = Student::phoneDigits($phone);

        if ($digits === null) {
            return collect();
        }

        return Student::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where('phone_digits', $digits)
            ->where('status', StudentStatus::Active)
            ->whereNotNull('password')
            ->whereHas('team')
            ->with('trainer:id,name')
            ->orderBy('name')
            ->limit(self::MAX_CANDIDATES)
            ->get()
            ->filter(fn (Student $student) => Hash::check($password, (string) $student->password))
            ->values();
    }
}
