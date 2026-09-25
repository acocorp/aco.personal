<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;

class DeleteAppointments
{
    /**
     * Delete one session, or it and every later session of its weekly series.
     */
    public function handle(Appointment $appointment, bool $following = false): int
    {
        if (! $following || $appointment->series_id === null) {
            return (int) $appointment->delete();
        }

        return Appointment::query()
            ->where('series_id', $appointment->series_id)
            ->where('starts_at', '>=', $appointment->starts_at)
            ->delete();
    }
}
