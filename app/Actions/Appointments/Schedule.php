<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Schedule
{
    public const MAX_WEEKS = 26;

    /**
     * @return Collection<int, Appointment>
     */
    public function handle(Client $client, CarbonInterface $startsAt, int $minutes, int $weeks = 1, ?string $notes = null): Collection
    {
        $weeks = max(1, min($weeks, self::MAX_WEEKS));
        $seriesId = $weeks > 1 ? (string) Str::uuid() : null;

        return DB::transaction(fn () => collect(range(0, $weeks - 1))->map(function (int $week) use ($client, $startsAt, $minutes, $seriesId, $notes) {
            $start = $startsAt->copy()->addWeeks($week);

            return Appointment::create([
                'client_id' => $client->id,
                'trainer_id' => $client->trainerId(),
                'series_id' => $seriesId,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addMinutes($minutes),
                'status' => AppointmentStatus::Scheduled,
                'notes' => blank($notes) ? null : $notes,
            ]);
        }));
    }
}
