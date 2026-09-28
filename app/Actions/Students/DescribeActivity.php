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
            'created' => __('Student registered'),
            'updated' => $this->describeChanges($activity),
            'restriction_added' => __('Restriction added: :target (:severity)', ['target' => $target, 'severity' => $severity]),
            'restriction_updated' => __('Restriction updated: :target (:severity)', ['target' => $target, 'severity' => $severity]),
            'restriction_removed' => __('Restriction removed: :target', ['target' => $target]),
            'consent_recorded' => $activity->getProperty('by_guardian') ? __('Health consent recorded, given by the legal guardian') : __('Health consent recorded'),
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
            ->map(fn ($value, string $field) => match ($field) {
                'status' => __('Status changed to :status', ['status' => StudentStatus::tryFrom((string) $value)?->label()]),
                'personal_id' => __('Moved to :name', ['name' => User::query()->whereKey($value)->value('name') ?? __('another personal')]),
                default => null,
            })
            ->filter()
            ->implode(' · ');
    }
}
