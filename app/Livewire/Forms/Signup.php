<?php

namespace App\Livewire\Forms;

use App\Actions\Students;
use App\Models;
use App\Rules\PhoneNumber;
use App\Rules\Turnstile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class Signup extends Student
{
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
            'injuries' => ['nullable', Rule::in(['no', ...Students\SignUp::INJURY_ANSWERS])],
            'consent' => ['accepted'],
            'health' => ['nullable', 'string', 'max:2000'],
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
            'consent.accepted' => __('Tick the authorization to send your sign-up.'),
        ];
    }
}
