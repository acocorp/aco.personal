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
     * Rules shared by the create and edit student forms.
     *
     * The personal must be a member of the given team, so a student can never
     * be assigned to someone outside the organization.
     *
     * @param  array<int, string>  $goals  the goals ticked on the form
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function studentRules(int $teamId, array $goals = []): array
    {
        return [
            ...$this->studentDetailsRules($goals),
            'personalId' => [
                'required',
                'integer',
                Rule::exists('team_members', 'user_id')->where('team_id', $teamId),
            ],
        ];
    }

    /**
     * Who the student is and what they want, the fields the student also fills in
     * themselves on the sign-up link. Ticking Other among the goals asks for the
     * free-text goal, which says what it is.
     *
     * @param  array<int, string>  $goals  the goals ticked on the form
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
        return ['required', Rule::enum(StudentStatus::class)->only(StudentStatus::editable())];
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
