<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rule meeting one subject, while it lasts: the reason no second task opens for
 * it, even after the first is done by hand. Reached through its rule.
 *
 * @property int $id
 * @property int $task_rule_id
 * @property string $subject_key
 * @property int|null $student_id
 * @property int|null $task_id
 */
#[Fillable(['subject_key', 'student_id', 'task_id'])]
class TaskRuleMatch extends Model
{
    /**
     * @return BelongsTo<TaskRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(TaskRule::class, 'task_rule_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
