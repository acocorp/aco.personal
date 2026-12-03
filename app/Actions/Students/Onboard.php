<?php

namespace App\Actions\Students;

use App\Enums\StudentGoal;
use App\Models\Scopes\TeamScope;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Onboard
{
    public function __construct(private RecordHealthConsent $recordHealthConsent) {}

    /**
     * @param  array{name: string, phone?: ?string, whatsapp?: bool, email?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, injuries?: ?string, consent: bool, health?: ?string, password: string}  $data
     *
     * @throws InvalidArgumentException
     */
    public function handle(string $ulid, #[\SensitiveParameter] string $token, array $data): ?Student
    {
        if ($data['consent'] !== true) {
            throw new InvalidArgumentException('A sign-up needs the consent for health information.');
        }

        return DB::transaction(function () use ($ulid, $token, $data) {
            $found = SetPassword::studentFor($ulid, $token);
            $student = $found === null ? null : Student::query()->withoutGlobalScope(TeamScope::class)->lockForUpdate()->find($found->id);

            if ($student === null || $student->hasAccess()) {
                return null;
            }

            Password::broker('students')->deleteToken($student);

            $student->fill([
                'name' => Str::squish($data['name']),
                'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
                'whatsapp' => $data['whatsapp'] ?? true,
                'email' => blank($data['email'] ?? null) ? null : $data['email'],
                'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
                'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
                'goals' => StudentGoal::normalize($data['goals'] ?? []),
            ]);
            $student->password = $data['password'];

            $student->disableLogging()->save();
            $student->enableLogging();

            activity()
                ->performedOn($student)
                ->event('signup_completed')
                ->log('signup_completed');

            $this->recordHealthConsent->handle(null, $student);

            if (($data['injuries'] ?? null) === 'yes') {
                $answer = __('has an injury, pain or limitation');
                $student->notes()->create([
                    'author_id' => null,
                    'body' => filled($data['health'] ?? null)
                        ? __('Told by the student at sign-up (:answer): :text', ['answer' => $answer, 'text' => trim($data['health'])])
                        : __('Told by the student at sign-up: :answer.', ['answer' => $answer]),
                ]);
            }

            return $student;
        });
    }
}
