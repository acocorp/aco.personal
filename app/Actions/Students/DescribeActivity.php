<?php

namespace App\Actions\Students;

use App\Enums\RestrictionSeverity;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Spatie\Activitylog\Models\Activity;

class DescribeActivity
{
    public function handle(Activity $activity): string
    {
        $target = (string) $activity->getProperty('target_name');
        $severity = RestrictionSeverity::tryFrom((string) $activity->getProperty('severity'))?->label();

        return match ($activity->event) {
            'created' => __('Student registered'),
            'signup_completed' => __('Finished the sign-up on their link'),
            'updated' => $this->describeChanges($activity),
            'restriction_added' => __('Restriction added: :target (:severity)', ['target' => $target, 'severity' => $severity]),
            'restriction_updated' => __('Restriction updated: :target (:severity)', ['target' => $target, 'severity' => $severity]),
            'restriction_removed' => __('Restriction removed: :target', ['target' => $target]),
            'consent_recorded' => match (true) {
                $activity->getProperty('through_link') && $activity->getProperty('by_guardian') => __('Health consent given on the link by the legal guardian'),
                (bool) $activity->getProperty('through_link') => __('Health consent given by the student on the link'),
                $activity->getProperty('at_signup') && $activity->getProperty('by_guardian') => __('Health consent given at sign-up by the legal guardian'),
                (bool) $activity->getProperty('at_signup') => __('Health consent given by the student at sign-up'),
                $activity->getProperty('at_creation') && $activity->getProperty('by_guardian') => __('Health consent confirmed when adding the student, given by the legal guardian'),
                (bool) $activity->getProperty('at_creation') => __('Health consent confirmed when adding the student'),
                (bool) $activity->getProperty('by_guardian') => __('Health consent recorded, given by the legal guardian'),
                default => __('Health consent recorded'),
            },
            'consent_revoked' => __('Health consent withdrawn'),
            'session_logged' => __('Workout logged: :workout (:status)', [
                'workout' => (string) $activity->getProperty('workout'),
                'status' => SessionStatus::tryFrom((string) $activity->getProperty('status'))?->label(),
            ]),
            'session_removed' => __('Logged workout removed: :workout of :date', [
                'workout' => (string) $activity->getProperty('workout'),
                'date' => Date::parse((string) $activity->getProperty('performed_on'))->format('d/m'),
            ]),
            default => '',
        };
    }

    private function describeChanges(Activity $activity): string
    {
        /** @var array<string, mixed> $changes */
        $changes = $activity->attribute_changes?->get('attributes', []) ?? [];

        return collect($changes)
            ->map(fn ($value, string $field) => match (true) {
                $field === 'status' => __('Status changed to :status', ['status' => StudentStatus::tryFrom((string) $value)?->label()]),
                $field === 'responsible_id' && $value === null => __('Left without a responsible'),
                $field === 'responsible_id' => __('Moved to :name', ['name' => User::query()->whereKey($value)->value('name') ?? __('another trainer')]),
                default => null,
            })
            ->filter()
            ->implode(' · ');
    }
}
