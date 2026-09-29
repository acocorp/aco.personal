<?php

namespace App\Actions\Tasks;

use App\Enums\TaskAssignTo;
use App\Enums\TaskStatus;
use App\Models\Scopes\TeamScope;
use App\Models\Task;
use App\Models\TaskRule;
use App\Models\TaskRuleMatch;
use App\Tasks\Triggers\TriggerMatch;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ReconcileTaskRules
{
    /**
     * Bring a team's automated tasks in line with the data: for each enabled rule, a
     * subject that newly meets it opens a task, and one that no longer does closes
     * its task, if still open, as resolved on its own. A subject that still meets it
     * opens nothing new, even when its task was done by hand. For one student, only
     * their subjects are looked at. Runs without anyone signed in, so every query
     * names the team.
     *
     * @return array{opened: int, closed: int}
     */
    public function handle(int $teamId, ?int $studentId = null, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $counts = ['opened' => 0, 'closed' => 0];

        $rules = TaskRule::query()->withoutGlobalScope(TeamScope::class)
            ->where('team_id', $teamId)
            ->where('enabled', true)
            ->get();

        foreach ($rules as $rule) {
            $trigger = $rule->trigger();

            if ($trigger === null) {
                continue;
            }

            $current = $trigger->matches($teamId, $rule->params ?? [], $studentId, $now);

            DB::transaction(function () use ($rule, $current, $studentId, $now, &$counts) {
                $known = $rule->matches()
                    ->when($studentId !== null, fn ($query) => $query->where('student_id', $studentId))
                    ->get()
                    ->keyBy('subject_key');

                foreach ($current->diffKeys($known) as $match) {
                    $row = $rule->matches()->createOrFirst(['subject_key' => $match->key], ['student_id' => $match->studentId]);

                    if ($row->wasRecentlyCreated) {
                        $row->update(['task_id' => $this->open($rule, $match, $now)->id]);
                        $counts['opened']++;
                    }
                }

                foreach ($known->diffKeys($current) as $row) {
                    $counts['closed'] += $this->close($row, $now) ? 1 : 0;
                    $row->delete();
                }
            });
        }

        return $counts;
    }

    private function open(TaskRule $rule, TriggerMatch $match, CarbonInterface $now): Task
    {
        $assignee = match ($rule->assign_to) {
            TaskAssignTo::Personal => $match->personalId,
            TaskAssignTo::Member => $rule->assignee_id,
            TaskAssignTo::Nobody => null,
        };

        $inTeam = $assignee !== null && DB::table('team_members')->where('team_id', $rule->team_id)->where('user_id', $assignee)->exists();

        // team_id is set, not mass assigned: no one is signed in to fill it from.
        $task = new Task([
            'title' => mb_substr(TaskRule::withValues($rule->title, $match->values), 0, 160),
            'description' => TaskRule::withValues($rule->description, $match->values),
            'status' => TaskStatus::Todo,
            'priority' => $rule->priority,
            'position' => ChangeTaskStatus::endOf($rule->team_id, TaskStatus::Todo),
            'assignee_id' => $inTeam ? $assignee : null,
            'due_on' => $rule->due_in_days !== null ? $now->copy()->startOfDay()->addDays($rule->due_in_days) : null,
            'student_id' => $match->studentId,
            'program_id' => $match->programId,
            'workout_id' => $match->workoutId,
            'task_rule_id' => $rule->id,
        ]);
        $task->team_id = $rule->team_id;
        $task->save();

        return $task;
    }

    private function close(TaskRuleMatch $row, CarbonInterface $now): bool
    {
        $task = $row->task_id
            ? Task::query()->withoutGlobalScope(TeamScope::class)->whereKey($row->task_id)->where('status', '!=', TaskStatus::Done->value)->first()
            : null;

        if ($task === null) {
            return false;
        }

        $task->update([
            'status' => TaskStatus::Done,
            'position' => 0,
            'completed_at' => $now,
            'completed_by' => null,
            'resolved_automatically' => true,
        ]);

        return true;
    }
}
