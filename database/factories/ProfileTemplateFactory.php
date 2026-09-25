<?php

namespace Database\Factories;

use App\Models\ProfileTemplate;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProfileTemplate>
 */
class ProfileTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'name' => fake()->unique()->word(),
            'tags' => [fake()->word(), fake()->word()],
        ];
    }
}
