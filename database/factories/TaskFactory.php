<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(),
            'status' => TaskStatus::Todo,
            'priority' => TaskPriority::Normal,
        ];
    }

    /**
     * In the user's current team, created by them.
     */
    public function by(User $user): static
    {
        return $this->state(fn () => [
            'team_id' => $user->current_team_id,
            'created_by' => $user->id,
        ]);
    }
}
