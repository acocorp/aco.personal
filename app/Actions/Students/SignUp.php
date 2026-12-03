<?php

namespace App\Actions\Students;

use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Models\Membership;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SignUp
{
    public function __construct(private RecordHealthConsent $recordHealthConsent) {}

    public const INJURY_ANSWERS = ['yes', 'unsure'];

    /**
     * @param  array{name: string, phone?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, injuries?: ?string, consent: bool, health?: ?string, password: string}  $data
     *
     * @throws InvalidArgumentException
     */
    public function handle(string $code, array $data): ?Student
    {
        if ($data['consent'] !== true) {
            throw new InvalidArgumentException('A sign-up needs the consent for health information.');
        }

        $membership = Membership::forSignupCode($code);

        if ($membership === null) {
            return null;
        }

        return DB::transaction(function () use ($membership, $data) {
            $student = new Student([
                'trainer_id' => $membership->user_id,
                'name' => Str::squish($data['name']),
                'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
                'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
                'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
                'goals' => StudentGoal::normalize($data['goals'] ?? []),
                'status' => StudentStatus::Active,
            ]);
            $student->team_id = $membership->team_id;
            $student->password = $data['password'];

            $student->disableLogging()->save();
            $student->enableLogging();

            activity()
                ->performedOn($student)
                ->event('signup_completed')
                ->log('signup_completed');

            $this->recordHealthConsent->handle(null, $student);

            $injuries = $data['injuries'] ?? null;

            if (in_array($injuries, self::INJURY_ANSWERS, true)) {
                $answer = $injuries === 'yes' ? __('has an injury, pain or limitation') : __('not sure about an injury, pain or limitation');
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
