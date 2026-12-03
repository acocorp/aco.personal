<?php

namespace App\Livewire\Forms;

use App\Models;
use App\Rules\PhoneNumber;
use App\Rules\Turnstile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class Signup extends Student
{
    public const STEPS = [
        'about' => ['name', 'birthDate', 'phone'],
        'goals' => ['goals', 'goal'],
        'consent' => ['consent'],
        'health' => ['injuries', 'health'],
        'password' => ['password', 'captcha'],
    ];

    public string $injuries = '';

    public bool $consent = false;

    public string $health = '';

    public string $password = '';

    public string $website = '';

    public string $captcha = '';

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            ...parent::rules(),
            'phone' => ['required', 'string', 'max:30', new PhoneNumber],
            'injuries' => ['required', Rule::in(['no', 'yes'])],
            'consent' => ['accepted'],
            'health' => [Rule::requiredIf($this->injuries === 'yes'), 'nullable', 'string', 'max:2000'],
            'password' => ['required', 'string', Password::min(Models\Student::PASSWORD_MIN_LENGTH)],
            'captcha' => [new Turnstile],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'injuries.required' => __('Answer yes or no.'),
            'health.required' => __('Tell what it is.'),
            'consent.accepted' => __('Tick the authorization to send your sign-up.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rulesOf(string $step): array
    {
        return array_filter($this->getRules(), fn (string $key) => in_array(Str::before($key, '.'), self::STEPS[$step], true), ARRAY_FILTER_USE_KEY);
    }

    public static function stepOf(string $key): ?string
    {
        $field = Str::of($key)->after('form.')->before('.')->toString();

        foreach (self::STEPS as $step => $fields) {
            if (in_array($field, $fields, true)) {
                return $step;
            }
        }

        return null;
    }

    public static function move(string $step, int $by): string
    {
        $steps = array_keys(self::STEPS);
        $at = (int) array_search($step, $steps, true) + $by;

        return $steps[max(0, min(count($steps) - 1, $at))];
    }
}
