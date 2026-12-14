<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): bool
    {
        return $appointment->client !== null && Gate::forUser($user)->allows('view', $appointment->client);
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $appointment->client !== null && Gate::forUser($user)->allows('update', $appointment->client);
    }

    public function delete(User $user, Appointment $appointment): bool
    {
        return $this->update($user, $appointment);
    }
}
