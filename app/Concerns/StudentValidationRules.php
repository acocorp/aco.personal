<?php

namespace App\Concerns;

use App\Enums\StudentStatus;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait StudentValidationRules
{
    /**
     * Rules shared by the create and edit student forms.
     *
     * The personal must be a member of the given team, so a student can never
     * be assigned to someone outside the organization.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function studentRules(int $teamId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'birthDate' => ['nullable', 'date', 'after:1900-01-01', 'before:today'],
            'goal' => ['nullable', 'string', 'max:2000'],
            'personalId' => [
                'required',
                'integer',
                Rule::exists('team_members', 'user_id')->where('team_id', $teamId),
            ],
        ];
    }

    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function studentStatusRules(): array
    {
        return ['required', Rule::enum(StudentStatus::class)];
    }

    /**
     * The optional starting profile: one of the given team's profile templates.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function profileTemplateRules(int $teamId): array
    {
        return ['nullable', 'integer', Rule::exists('profile_templates', 'id')->where('team_id', $teamId)];
    }
}
