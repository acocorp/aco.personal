<?php

namespace App\Livewire\Concerns;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

trait MarksAppointments
{
    public function mark(string $ulid, string $status): void
    {
        $new = AppointmentStatus::tryFrom($status);
        abort_if($new === null, 422);

        $appointment = Appointment::visibleTo(Auth::user())->with('student')->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('update', $appointment);

        $appointment->update(['status' => $new]);

        $this->announceMark($appointment);

        $this->marked();
    }

    protected function announceMark(Appointment $appointment): void
    {
        Flux::toast(text: __(':name: :status.', ['name' => $appointment->student?->name, 'status' => $appointment->status->label()]));
    }

    protected function marked(): void {}
}
