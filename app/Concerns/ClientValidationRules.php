<?php

namespace App\Concerns;

use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ClientValidationRules
{
    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function responsibleRules(int $teamId): array
    {
        return ['nullable', 'integer', Rule::exists('team_members', 'user_id')->where('team_id', $teamId)];
    }

    /**
     * @param  array<int, string>  $goals
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function clientDetailsRules(array $goals = []): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:30', new PhoneNumber],
            'whatsapp' => ['boolean'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'birthDate' => ['nullable', 'date', 'after:1900-01-01', 'before:today'],
            'goals' => ['array'],
            'goals.*' => [Rule::enum(ClientGoal::class)],
            'goal' => [Rule::requiredIf(in_array(ClientGoal::Other->value, $goals, true)), 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function clientMessages(): array
    {
        return [
            'goal.required' => __('Tell what the other goal is.'),
            'phone.required_without' => __('Add a phone or an e-mail.'),
        ];
    }

    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function clientStatusRules(): array
    {
        return ['required', Rule::enum(ClientStatus::class)];
    }

    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function profileTemplateRules(int $teamId): array
    {
        return ['nullable', 'integer', Rule::exists('profile_templates', 'id')->where('team_id', $teamId)];
    }
}
