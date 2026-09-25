<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class AppointmentPolicy
{
    /**
     * Sessions follow their student: whoever manages the student manages the agenda.
     */
    public function view(User $user, Appointment $appointment): bool
    {
        return $appointment->student !== null && Gate::forUser($user)->allows('view', $appointment->student);
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $appointment->student !== null && Gate::forUser($user)->allows('update', $appointment->student);
    }

    public function delete(User $user, Appointment $appointment): bool
    {
        return $this->update($user, $appointment);
    }
}
