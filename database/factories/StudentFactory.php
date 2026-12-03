<?php

namespace Database\Factories;

use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trainer_id' => User::factory(),
            'team_id' => fn (array $attributes) => User::query()->whereKey($attributes['trainer_id'])->value('current_team_id'),
            'name' => fake()->name(),
            'phone' => fake()->numerify('(##) 9####-####'),
            'birth_date' => fake()->dateTimeBetween('-70 years', '-15 years'),
            'goal' => fake()->sentence(),
            'status' => StudentStatus::Active,
            'consent_at' => now(),
        ];
    }

    public function ownedBy(User $trainer): static
    {
        return $this->state(fn () => [
            'trainer_id' => $trainer->id,
            'team_id' => $trainer->current_team_id,
        ]);
    }
}
