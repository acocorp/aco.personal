<?php

namespace App\Concerns;

use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait StudentValidationRules
{
    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function trainerRules(int $teamId): array
    {
        return ['required', 'integer', Rule::exists('team_members', 'user_id')->where('team_id', $teamId)];
    }

    /**
     * @param  array<int, string>  $goals
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function studentDetailsRules(array $goals = []): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'birthDate' => ['nullable', 'date', 'after:1900-01-01', 'before:today'],
            'goals' => ['array'],
            'goals.*' => [Rule::enum(StudentGoal::class)],
            'goal' => [Rule::requiredIf(in_array(StudentGoal::Other->value, $goals, true)), 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function studentMessages(): array
    {
        return ['goal.required' => __('Tell what the other goal is.')];
    }

    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function studentStatusRules(): array
    {
        return ['required', Rule::enum(StudentStatus::class)];
    }

    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function profileTemplateRules(int $teamId): array
    {
        return ['nullable', 'integer', Rule::exists('profile_templates', 'id')->where('team_id', $teamId)];
    }
}
