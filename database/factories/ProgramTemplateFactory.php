<?php

namespace Database\Factories;

use App\Models\ProgramTemplate;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProgramTemplate>
 */
class ProgramTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'name' => fake()->unique()->words(2, true),
            'description' => null,
            'duration_weeks' => 8,
            'tags' => [],
        ];
    }

    /**
     * In the user's current team, written by them.
     */
    public function by(User $user): static
    {
        return $this->state(fn () => [
            'team_id' => $user->current_team_id,
            'user_id' => $user->id,
        ]);
    }
}
