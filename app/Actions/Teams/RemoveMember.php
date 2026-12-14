<?php

namespace App\Actions\Teams;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Scopes\TeamScope;
use App\Models\Student;
use App\Models\Task;
use App\Models\TaskRule;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

class RemoveMember
{
    public function handle(Team $team, User $member, ?User $heir = null): void
    {
        $fallback = $heir ?? $team->owner();

        if ($fallback === null || $fallback->is($member)) {
            throw new LogicException('A removed member needs another member to take over their sessions and tasks.');
        }

        DB::transaction(function () use ($team, $member, $heir, $fallback) {
            $this->students($team, $member)->eachById(fn (Student $student) => $student->update(['responsible_id' => $heir?->id]));
            $this->tasks($team, $member)->eachById(fn (Task $task) => $task->update(['assignee_id' => $fallback->id]));
            $this->appointments($team, $member)->update(['trainer_id' => $fallback->id]);
            $this->rules($team, $member)->update(['assignee_id' => $fallback->id]);

            $team->memberships()->where('user_id', $member->id)->delete();
        });

        if ($member->isCurrentTeam($team)) {
            $member->resetTeam($team);
        }
    }

    public function holds(Team $team, User $member): bool
    {
        return $this->students($team, $member)->exists()
            || $this->tasks($team, $member)->exists()
            || $this->appointments($team, $member)->exists()
            || $this->rules($team, $member)->exists();
    }

    /**
     * @return Builder<Student>
     */
    private function students(Team $team, User $member): Builder
    {
        return Student::withoutGlobalScope(TeamScope::class)
            ->withTrashed()
            ->where('team_id', $team->id)
            ->where('responsible_id', $member->id);
    }

    /**
     * @return Builder<Task>
     */
    private function tasks(Team $team, User $member): Builder
    {
        return Task::withoutGlobalScope(TeamScope::class)
            ->open()
            ->where('team_id', $team->id)
            ->where('assignee_id', $member->id);
    }

    /**
     * @return Builder<Appointment>
     */
    private function appointments(Team $team, User $member): Builder
    {
        return Appointment::withoutGlobalScope(TeamScope::class)
            ->where('team_id', $team->id)
            ->where('trainer_id', $member->id)
            ->where('status', AppointmentStatus::Scheduled)
            ->where('starts_at', '>=', now());
    }

    /**
     * @return Builder<TaskRule>
     */
    private function rules(Team $team, User $member): Builder
    {
        return TaskRule::withoutGlobalScope(TeamScope::class)
            ->where('team_id', $team->id)
            ->where('assignee_id', $member->id);
    }
}
