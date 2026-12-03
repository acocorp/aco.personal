<?php

namespace App\Livewire\Forms;

use App\Models;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class Signup extends Student
{
    public string $injuries = '';

    public bool $consent = false;

    public string $health = '';

    public string $password = '';

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            ...parent::rules(),
            'injuries' => ['required', Rule::in(['no', 'yes'])],
            'consent' => ['accepted'],
            'health' => [Rule::requiredIf($this->injuries === 'yes'), 'nullable', 'string', 'max:2000'],
            'password' => ['required', 'string', Password::min(Models\Student::PASSWORD_MIN_LENGTH)],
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
}
