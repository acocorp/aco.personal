<?php

namespace App\Livewire\Concerns;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Marks a session done, missed or canceled straight from a list (the dashboard,
 * the agenda's day), without opening it. Pages clear their own caches in marked().
 */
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

    /**
     * Tells the personal what changed. Pages that confirm in place override it.
     */
    protected function announceMark(Appointment $appointment): void
    {
        Flux::toast(text: __(':name: :status.', ['name' => $appointment->student?->name, 'status' => $appointment->status->label()]));
    }

    protected function marked(): void
    {
        //
    }
}
