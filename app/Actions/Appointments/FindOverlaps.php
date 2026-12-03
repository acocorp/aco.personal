<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class FindOverlaps
{
    /**
     * @return Collection<int, Appointment>
     */
    public function handle(int $trainerId, CarbonInterface $startsAt, int $minutes, int $weeks = 1, ?int $exceptId = null): Collection
    {
        return collect(range(0, max(1, $weeks) - 1))
            ->flatMap(function (int $week) use ($trainerId, $startsAt, $minutes, $exceptId) {
                $start = $startsAt->copy()->addWeeks($week);

                return Appointment::query()
                    ->with('student:id,name')
                    ->where('trainer_id', $trainerId)
                    ->where('status', '!=', AppointmentStatus::Canceled)
                    ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
                    ->overlapping($start, $start->copy()->addMinutes($minutes))
                    ->get();
            })
            ->unique('id')
            ->values();
    }
}
