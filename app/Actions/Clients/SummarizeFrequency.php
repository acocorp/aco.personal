<?php

namespace App\Actions\Clients;

use App\Enums\AppointmentStatus;
use App\Enums\SessionStatus;
use App\Models\Client;
use Carbon\CarbonInterface;

class SummarizeFrequency
{
    /**
     * @return array{weeks: list<array{start: CarbonInterface, count: int}>, last30: int, attended: int, missed: int}
     */
    public function handle(Client $client, int $weeks = 8): array
    {
        $firstWeek = now()->startOfWeek(CarbonInterface::MONDAY)->subWeeks($weeks - 1);

        $done = $client->sessions()
            ->reorder()
            ->where('status', '!=', SessionStatus::Skipped)
            ->where('performed_on', '>=', min($firstWeek, now()->subDays(29))->toDateString())
            ->pluck('performed_on');

        $series = array_values(collect(range(0, $weeks - 1))->map(function (int $offset) use ($firstWeek, $done) {
            $start = $firstWeek->copy()->addWeeks($offset);
            $end = $start->copy()->endOfWeek(CarbonInterface::SUNDAY);

            return [
                'start' => $start,
                'count' => $done->filter(fn (CarbonInterface $day) => $day->betweenIncluded($start, $end))->count(),
            ];
        })->all());

        $attendance = $client->appointments()
            ->reorder()
            ->whereBetween('starts_at', [now()->subDays(30), now()])
            ->whereIn('status', [AppointmentStatus::Done, AppointmentStatus::Missed])
            ->pluck('status');

        return [
            'weeks' => $series,
            'last30' => $done->filter(fn (CarbonInterface $day) => $day->gte(now()->subDays(29)->startOfDay()))->count(),
            'attended' => $attendance->filter(fn (AppointmentStatus $status) => $status === AppointmentStatus::Done)->count(),
            'missed' => $attendance->filter(fn (AppointmentStatus $status) => $status === AppointmentStatus::Missed)->count(),
        ];
    }
}
