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
    /**
     * One line for an event of the student's history, or '' for events not worth showing.
     * Health events carry only the target and the severity, never free text.
     */
    public function handle(Activity $activity): string
    {
        $target = (string) $activity->getProperty('target_name');
        $severity = RestrictionSeverity::tryFrom((string) $activity->getProperty('severity'))?->label();

        return match ($activity->event) {
            'created' => ($activity->attribute_changes?->get('attributes')['status'] ?? null) === StudentStatus::Invited->value
                ? __('Sign-up link sent to the student')
                : __('Student registered'),
            'signup_completed' => __('Sign-up completed by the student'),
            'updated' => $this->describeChanges($activity),
            'restriction_added' => __('Restriction added: :target (:severity)', ['target' => $target, 'severity' => $severity]),
            'restriction_updated' => __('Restriction updated: :target (:severity)', ['target' => $target, 'severity' => $severity]),
            'restriction_removed' => __('Restriction removed: :target', ['target' => $target]),
            'consent_recorded' => match (true) {
                $activity->getProperty('at_signup') && $activity->getProperty('by_guardian') => __('Health consent given at sign-up by the legal guardian, :name', ['name' => (string) $activity->getProperty('guardian_name')]),
                (bool) $activity->getProperty('at_signup') => __('Health consent given by the student at sign-up'),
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
        /** @var array<string, mixed> $old */
        $old = $activity->attribute_changes?->get('old', []) ?? [];

        return collect($changes)
            ->map(fn ($value, string $field) => match (true) {
                // Leaving Invited is the student completing the sign-up, its own line (signup_completed).
                $field === 'status' && ($old['status'] ?? null) === StudentStatus::Invited->value => null,
                $field === 'status' => __('Status changed to :status', ['status' => StudentStatus::tryFrom((string) $value)?->label()]),
                $field === 'personal_id' => __('Moved to :name', ['name' => User::query()->whereKey($value)->value('name') ?? __('another personal')]),
                default => null,
            })
            ->filter()
            ->implode(' · ');
    }
}
