<?php

namespace App\Jobs;

use App\Actions\Tasks\ReconcileTaskRules;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Workout;
use App\Models\WorkoutItem;
use App\Models\WorkoutSession;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Reconciles one student's automated tasks after their data changed: cloning a
 * phase closes "Clone the phase", logging a workout closes "Contact", without
 * waiting for the scheduler. One at a time per student.
 */
class ReconcileStudentTasks implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 30;

    public function __construct(public int $teamId, public int $studentId)
    {
        //
    }

    public function uniqueId(): string
    {
        return $this->teamId.':'.$this->studentId;
    }

    public function handle(ReconcileTaskRules $reconcile): void
    {
        $reconcile->handle($this->teamId, $this->studentId);
    }

    /**
     * Queue it for the student a saved or deleted record belongs to, once the
     * transaction commits, when the team has automations on.
     */
    public static function after(Model $model): void
    {
        if (! config('tasks.automations')) {
            return;
        }

        $studentId = match (true) {
            $model instanceof Student => $model->id,
            $model instanceof Program, $model instanceof WorkoutSession, $model instanceof Appointment => $model->student_id,
            $model instanceof Workout => $model->program_id ? DB::table('programs')->where('id', $model->program_id)->value('student_id') : null,
            $model instanceof WorkoutItem => DB::table('workouts')->join('programs', 'programs.id', '=', 'workouts.program_id')->where('workouts.id', $model->workout_id)->value('programs.student_id'),
            default => null,
        };

        $teamId = $studentId ? DB::table('students')->where('id', $studentId)->value('team_id') : null;

        if ($teamId === null || ! DB::table('task_rules')->where('team_id', $teamId)->where('enabled', true)->exists()) {
            return;
        }

        dispatch(new self((int) $teamId, (int) $studentId))->afterCommit();
    }
}
