<?php

namespace App\Tasks\Triggers;

use App\Enums\AppointmentStatus;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

class AttendancePending extends Trigger
{
    public function key(): string
    {
        return 'attendance_pending';
    }

    public function label(): string
    {
        return __('Attendance not marked');
    }

    public function summary(array $params): string
    {
        return __('A session ended without its attendance marked');
    }

    public function placeholders(): array
    {
        return ['aluno', 'data'];
    }

    public function defaultTitle(): string
    {
        return __('Mark the attendance of {aluno}');
    }

    public function defaultDescription(): string
    {
        return __('The session of {data} is still scheduled. Mark whether {aluno} came.');
    }

    public function matches(int $teamId, array $params, ?int $studentId, CarbonInterface $now): Collection
    {
        return $this->students($teamId, $studentId)
            ->join('appointments as a', 'a.student_id', '=', 's.id')
            ->where('a.team_id', $teamId)
            ->where('a.status', AppointmentStatus::Scheduled->value)
            ->where('a.ends_at', '<', $now)
            ->get(['a.id', 'a.starts_at', 's.id as student_id', 's.name as student_name', 's.responsible_id'])
            ->mapWithKeys(fn (object $row) => ['appointment:'.$row->id => new TriggerMatch(
                key: 'appointment:'.$row->id,
                studentId: (int) $row->student_id,
                responsibleId: $row->responsible_id !== null ? (int) $row->responsible_id : null,
                values: ['aluno' => $row->student_name, 'data' => Date::parse($row->starts_at)->format('d/m H:i')],
            )]);
    }
}
