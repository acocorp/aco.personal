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
            'personal_id' => User::factory(),
            'team_id' => fn (array $attributes) => User::query()->whereKey($attributes['personal_id'])->value('current_team_id'),
            'name' => fake()->name(),
            'phone' => fake()->numerify('(##) 9####-####'),
            'birth_date' => fake()->dateTimeBetween('-70 years', '-15 years'),
            'goal' => fake()->sentence(),
            'status' => StudentStatus::Active,
            'consent_at' => now(),
        ];
    }

    public function ownedBy(User $personal): static
    {
        return $this->state(fn () => [
            'personal_id' => $personal->id,
            'team_id' => $personal->current_team_id,
        ]);
    }
}
