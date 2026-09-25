<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class FindOverlaps
{
    /**
     * The personal's other sessions that clash with each weekly occurrence.
     * Only a warning: some personals train two students at once on purpose.
     *
     * @return Collection<int, Appointment>
     */
    public function handle(int $personalId, CarbonInterface $startsAt, int $minutes, int $weeks = 1, ?int $exceptId = null): Collection
    {
        return collect(range(0, max(1, $weeks) - 1))
            ->flatMap(function (int $week) use ($personalId, $startsAt, $minutes, $exceptId) {
                $start = $startsAt->copy()->addWeeks($week);

                return Appointment::query()
                    ->with('student:id,name')
                    ->where('personal_id', $personalId)
                    ->where('status', '!=', AppointmentStatus::Canceled)
                    ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
                    ->overlapping($start, $start->copy()->addMinutes($minutes))
                    ->get();
            })
            ->unique('id')
            ->values();
    }
}
