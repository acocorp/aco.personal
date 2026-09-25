<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ScheduleAppointments
{
    public const MAX_WEEKS = 26;

    /**
     * Schedule a session with the student's personal, optionally repeating
     * weekly. Repeats share a series id so they can be removed together.
     *
     * @return Collection<int, Appointment>
     */
    public function handle(Student $student, CarbonInterface $startsAt, int $minutes, int $weeks = 1, ?string $notes = null): Collection
    {
        $weeks = max(1, min($weeks, self::MAX_WEEKS));
        $seriesId = $weeks > 1 ? (string) Str::uuid() : null;

        return DB::transaction(fn () => collect(range(0, $weeks - 1))->map(function (int $week) use ($student, $startsAt, $minutes, $seriesId, $notes) {
            $start = $startsAt->copy()->addWeeks($week);

            return Appointment::create([
                'student_id' => $student->id,
                'personal_id' => $student->personal_id,
                'series_id' => $seriesId,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addMinutes($minutes),
                'status' => AppointmentStatus::Scheduled,
                'notes' => blank($notes) ? null : $notes,
            ]);
        }));
    }
}
