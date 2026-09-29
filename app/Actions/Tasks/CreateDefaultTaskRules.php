<?php

namespace App\Actions\Tasks;

use App\Enums\TaskAssignTo;
use App\Enums\TaskPriority;
use App\Models\Scopes\TeamScope;
use App\Models\TaskRule;
use App\Models\Team;
use App\Tasks\Triggers\Triggers;

class CreateDefaultTaskRules
{
    /**
     * Every automation the system offers, for a new team: "Clone the phase" and
     * "Create a phase" on, as the agenda already asked for them; the others off,
     * ready to switch on. Tasks go to the student's personal. A team that has
     * rules already is left as it is.
     */
    public function handle(Team $team): void
    {
        if (TaskRule::query()->withoutGlobalScope(TeamScope::class)->where('team_id', $team->id)->exists()) {
            return;
        }

        $defaults = [
            'phase_ending' => ['enabled' => true, 'priority' => TaskPriority::High, 'due_in_days' => 3],
            'without_phase' => ['enabled' => true, 'priority' => TaskPriority::Normal, 'due_in_days' => 3],
            'absent' => ['enabled' => false, 'priority' => TaskPriority::Normal, 'due_in_days' => 2],
            'workout_empty' => ['enabled' => false, 'priority' => TaskPriority::Normal, 'due_in_days' => 2],
            'attendance_pending' => ['enabled' => false, 'priority' => TaskPriority::Low, 'due_in_days' => 1],
        ];

        foreach (Triggers::all() as $key => $trigger) {
            TaskRule::query()->create([
                'team_id' => $team->id,
                'trigger' => $key,
                'params' => $trigger->normalize([]),
                'title' => $trigger->defaultTitle(),
                'description' => $trigger->defaultDescription(),
                'assign_to' => TaskAssignTo::Personal,
                ...$defaults[$key],
            ]);
        }
    }
}
