<?php

namespace App\Actions\Students;

use App\Enums\StudentStatus;
use App\Models\Scopes\TeamScope;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FindByLogin
{
    private const MAX_CANDIDATES = 10;

    /**
     * @return array{0: string, 1: string}|null
     */
    public static function key(string $contact): ?array
    {
        $contact = trim($contact);

        if (str_contains($contact, '@')) {
            return ['email', Str::lower($contact)];
        }

        $digits = Student::phoneDigits($contact);

        return $digits === null ? null : ['phone_digits', $digits];
    }

    /**
     * @return Collection<int, Student>
     */
    public function handle(string $contact, #[\SensitiveParameter] string $password): Collection
    {
        $key = self::key($contact);

        if ($key === null) {
            return collect();
        }

        return Student::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where($key[0], $key[1])
            ->where('status', StudentStatus::Active)
            ->whereNotNull('password')
            ->whereHas('team')
            ->with('responsible:id,name')
            ->orderBy('name')
            ->limit(self::MAX_CANDIDATES)
            ->get()
            ->filter(fn (Student $student) => Hash::check($password, (string) $student->password))
            ->values();
    }
}
