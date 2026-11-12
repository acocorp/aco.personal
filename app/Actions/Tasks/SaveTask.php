<?php

namespace App\Actions\Tasks;

use App\Enums\DurationUnit;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Program;
use App\Models\Student;
use App\Models\Task;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveTask
{
    public function __construct(private ChangeTaskStatus $changeStatus)
    {
        //
    }

    /**
     * Create a task, or update one. A workout brings its phase and student along,
     * and a phase its student, so a task about a workout also shows on the
     * student. What it links to and who does it must be in the actor's team;
     * a new task goes at the end of its column.
     *
     * @param  array{title: string, description: string, status?: string|null, priority: int|string, assigneeId?: int|null, dueOn?: string|null, recurrenceUnit?: string|null, recurrenceEvery?: int|null, studentId?: int|null, programId?: int|null, workoutId?: int|null}  $data
     */
    public function handle(User $actor, array $data, ?Task $task = null): Task
    {
        [$studentId, $programId, $workoutId] = $this->links($data);
        $assigneeId = $this->assignee($actor, $data['assigneeId'] ?? null);
        $unit = DurationUnit::tryFrom((string) ($data['recurrenceUnit'] ?? ''));
        $every = $unit ? max(1, (int) ($data['recurrenceEvery'] ?? 1)) : null;
        $status = TaskStatus::tryFrom((string) ($data['status'] ?? '')) ?? $task->status ?? TaskStatus::Todo;

        $attributes = [
            'title' => trim($data['title']),
            'description' => trim($data['description']),
            'priority' => TaskPriority::from((int) $data['priority']),
            'assignee_id' => $assigneeId,
            'due_on' => ($data['dueOn'] ?? null) ?: null,
            'recurrence_unit' => $unit,
            'recurrence_every' => $every,
            'student_id' => $studentId,
            'program_id' => $programId,
            'workout_id' => $workoutId,
        ];

        return DB::transaction(function () use ($actor, $task, $attributes, $status) {
            if ($task === null) {
                $done = $status === TaskStatus::Done;

                return Task::query()->create([
                    ...$attributes,
                    'status' => $status,
                    'position' => $done ? 0 : ChangeTaskStatus::endOf((int) $actor->current_team_id, $status),
                    'created_by' => $actor->id,
                    'completed_at' => $done ? now() : null,
                    'completed_by' => $done ? $actor->id : null,
                ]);
            }

            $task->update($attributes);
            $this->changeStatus->handle($actor, $task, $status);

            return $task;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{int|null, int|null, int|null}
     */
    private function links(array $data): array
    {
        $ids = array_map(fn ($id) => $id === null || $id === '' ? null : (int) $id, [
            'workout' => $data['workoutId'] ?? null,
            'program' => $data['programId'] ?? null,
            'student' => $data['studentId'] ?? null,
        ]);

        $workout = $ids['workout'] ? Workout::query()->whereKey($ids['workout'])->whereHas('program')->first() : null;
        $program = $workout->program ?? ($ids['program'] ? Program::query()->whereKey($ids['program'])->first() : null);
        $student = $program->student ?? ($ids['student'] ? Student::query()->whereKey($ids['student'])->first() : null);

        $mismatch = ($ids['workout'] && $workout === null)
            || ($ids['program'] && $program?->id !== $ids['program'])
            || ($ids['student'] && $student?->id !== $ids['student']);

        if ($mismatch) {
            throw ValidationException::withMessages(['studentId' => __('Pick a student, phase or workout of your team.')]);
        }

        return [$student?->id, $program?->id, $workout?->id];
    }

    private function assignee(User $actor, mixed $id): ?int
    {
        if ($id === null || $id === '') {
            return null;
        }

        $member = $actor->currentTeam?->members()->whereKey((int) $id)->exists();

        if (! $member) {
            throw ValidationException::withMessages(['assigneeId' => __('Pick someone from your team.')]);
        }

        return (int) $id;
    }
}
