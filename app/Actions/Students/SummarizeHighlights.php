<?php

namespace App\Actions\Students;

use App\Enums\AppointmentStatus;
use App\Enums\SessionStatus;
use App\Models\Program;
use App\Models\Student;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

class SummarizeHighlights
{
    public function __construct(
        private SummarizeFrequency $frequency,
        private SummarizeLoadProgression $loads,
    ) {}

    /**
     * @return array{planned: list<int>, done: list<int>, missed: list<int>, streak: int, adherence: ?int, record: ?array{name: string, max: float, gain: float}}
     */
    public function handle(Student $student, ?Program $program): array
    {
        $monday = now()->startOfWeek(CarbonInterface::MONDAY);
        $planned = $program?->weekdays() ?? [];

        $done = array_values($student->sessions()
            ->reorder()
            ->where('status', '!=', SessionStatus::Skipped)
            ->where('performed_on', '>=', $monday->toDateString())
            ->pluck('performed_on')
            ->map(fn (CarbonInterface $day) => $day->dayOfWeekIso)
            ->unique()
            ->all());

        $missed = array_values($student->appointments()
            ->reorder()
            ->whereBetween('starts_at', [$monday, now()])
            ->where('status', AppointmentStatus::Missed)
            ->pluck('starts_at')
            ->map(fn (CarbonInterface $day) => $day->dayOfWeekIso)
            ->unique()
            ->all());

        $record = $this->loads->handle($student)
            ->sortByDesc(fn (array $load) => $load['max'] - $load['first'])
            ->first();

        return [
            'planned' => $planned,
            'done' => $done,
            'missed' => $missed,
            'streak' => $this->streak($student, max(1, count($planned))),
            'adherence' => $program ? $this->adherence($student, $program) : null,
            'record' => $record ? ['name' => $record['name'], 'max' => $record['max'], 'gain' => $record['max'] - $record['first']] : null,
        ];
    }

    private function streak(Student $student, int $perWeek): int
    {
        $weeks = collect($this->frequency->handle($student, 12)['weeks'])->reverse()->values();
        $current = $weeks->shift();
        $streak = $current['count'] >= $perWeek ? 1 : 0;

        foreach ($weeks as $week) {
            if ($week['count'] < $perWeek) {
                break;
            }

            $streak++;
        }

        return $streak;
    }

    private function adherence(Student $student, Program $program): ?int
    {
        $until = min(now()->startOfDay(), $program->ends_on);
        $weekdays = $program->weekdays();

        if ($weekdays === [] || $program->starts_on->gt($until)) {
            return null;
        }

        $planned = 0;

        foreach (CarbonPeriod::create($program->starts_on, $until) as $day) {
            $planned += in_array($day->dayOfWeekIso, $weekdays, true) ? 1 : 0;
        }

        $sessions = $student->sessions()
            ->reorder()
            ->where('status', '!=', SessionStatus::Skipped)
            ->whereBetween('performed_on', [$program->starts_on->toDateString(), $until->toDateString()])
            ->count();

        return $planned === 0 ? null : min(100, (int) round($sessions / $planned * 100));
    }
}
