<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDay()->setTime(7, 0);

        return [
            'student_id' => Student::factory(),
            'personal_id' => fn (array $attributes) => Student::withoutGlobalScopes()->whereKey($attributes['student_id'])->value('personal_id'),
            'team_id' => fn (array $attributes) => Student::withoutGlobalScopes()->whereKey($attributes['student_id'])->value('team_id'),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'status' => AppointmentStatus::Scheduled,
        ];
    }
}
