<?php

namespace App\Actions\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Spatie\Activitylog\Models\Activity;

class DescribeTaskActivity
{
    /**
     * One line for an event of a task's history, or '' for one not worth showing.
     * Comments and the description never reach the log, only that they happened.
     */
    public function handle(Activity $activity): string
    {
        $name = (string) $activity->getProperty('name');

        return match ($activity->event) {
            'created' => ($rule = $activity->getProperty('rule'))
                ? __('Opened by the automation ":rule"', ['rule' => (string) $rule])
                : __('Created the task'),
            'updated' => $activity->getProperty('resolved')
                ? __('Closed on its own: it was resolved')
                : $this->describeChanges($activity),
            'commented' => __('Commented'),
            'attachment_added' => __('Attached :name', ['name' => $name]),
            'attachment_removed' => __('Removed :name', ['name' => $name]),
            'recurred' => ($due = $activity->getProperty('due_on'))
                ? __('The next one is due :date', ['date' => Date::parse((string) $due)->format('d/m/Y')])
                : __('The next one was created'),
            default => '',
        };
    }

    private function describeChanges(Activity $activity): string
    {
        /** @var array<string, mixed> $changes */
        $changes = $activity->attribute_changes?->get('attributes', []) ?? [];

        return collect($changes)
            ->map(fn ($value, string $field) => match ($field) {
                'status' => TaskStatus::tryFrom((string) $value) === TaskStatus::Done
                    ? __('Marked as done')
                    : __('Moved to :status', ['status' => TaskStatus::tryFrom((string) $value)?->label()]),
                'priority' => __('Priority: :priority', ['priority' => TaskPriority::tryFrom((int) $value)?->label()]),
                'assignee_id' => $value
                    ? __('Assigned to :name', ['name' => User::query()->whereKey($value)->value('name') ?? __('someone else')])
                    : __('Unassigned'),
                'due_on' => $value ? __('Due :date', ['date' => Date::parse((string) $value)->format('d/m/Y')]) : __('No due date'),
                'title' => __('Renamed'),
                default => null,
            })
            ->filter()
            ->implode(' · ');
    }
}
