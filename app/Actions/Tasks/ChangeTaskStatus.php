<?php

namespace App\Actions\Tasks;

use App\Enums\TaskStatus;
use App\Models\Scopes\TeamScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChangeTaskStatus
{
    /**
     * Move a task to another column, at its end. Done records who and when, and a
     * recurring task done for the first time comes back as a new one, due the
     * interval after its due date (or after today, without one). Reopening keeps
     * that next one. Returns the next task when one was created.
     */
    public function handle(User $actor, Task $task, TaskStatus $status): ?Task
    {
        if ($task->status === $status) {
            return null;
        }

        return DB::transaction(function () use ($actor, $task, $status) {
            $done = $status === TaskStatus::Done;

            $task->update([
                'status' => $status,
                'position' => $done ? 0 : self::endOf($task->team_id, $status),
                'completed_at' => $done ? now() : null,
                'completed_by' => $done ? $actor->id : null,
            ]);

            $recurred = Task::query()->withoutGlobalScope(TeamScope::class)->where('recurred_from_id', $task->id)->exists();

            return $done && $task->recurs() && ! $recurred ? $this->recur($task) : null;
        });
    }

    /**
     * The position after the last task of a team's column. The team is explicit so
     * this also works from the queue, where no one is signed in.
     */
    public static function endOf(int $teamId, TaskStatus $status): int
    {
        return (int) Task::query()->withoutGlobalScope(TeamScope::class)
            ->where('team_id', $teamId)
            ->where('status', $status)
            ->max('position') + 1;
    }

    private function recur(Task $task): Task
    {
        $unit = $task->recurrence_unit;
        $every = (int) $task->recurrence_every;

        $next = new Task([
            'title' => $task->title,
            'description' => $task->description,
            'status' => TaskStatus::Todo,
            'priority' => $task->priority,
            'position' => self::endOf($task->team_id, TaskStatus::Todo),
            'assignee_id' => $task->assignee_id,
            'due_on' => $unit?->after($task->due_on ?? now(), $every),
            'recurrence_unit' => $unit,
            'recurrence_every' => $every,
            'student_id' => $task->student_id,
            'program_id' => $task->program_id,
            'workout_id' => $task->workout_id,
            'recurred_from_id' => $task->id,
            'created_by' => $task->created_by,
        ]);
        $next->team_id = $task->team_id;
        $next->save();

        activity()->performedOn($task)->event('recurred')
            ->withProperties(['due_on' => $next->due_on?->toDateString()])
            ->log('recurred');

        return $next;
    }
}
