<?php

namespace App\Actions\Students;

use App\Models\SessionItemLog;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class SummarizeLoadProgression
{
    /** Loads kept per exercise for the trend line. */
    public const POINTS = 8;

    /**
     * The load lifted in each exercise over time, from the logged workouts: first,
     * latest and heaviest load, how many sessions had a load, and the latest loads
     * in order. Exercises done most often come first.
     *
     * @return Collection<int, array{key: string, name: string, sessions: int, first: float, last: float, max: float, lastOn: CarbonImmutable, series: list<float>}>
     */
    public function handle(Student $student, int $limit = 12): Collection
    {
        return SessionItemLog::query()
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_item_logs.workout_session_id')
            ->where('workout_sessions.student_id', $student->id)
            ->where('session_item_logs.done', true)
            ->whereNotNull('session_item_logs.load_kg')
            ->orderBy('workout_sessions.performed_on')
            ->orderBy('workout_sessions.id')
            ->toBase()
            ->get(['session_item_logs.exercise_key', 'session_item_logs.exercise_name', 'session_item_logs.load_kg', 'workout_sessions.performed_on'])
            ->groupBy('exercise_key')
            ->map(function (Collection $rows, string $key) {
                $loads = $rows->map(fn (object $row) => (float) $row->load_kg);

                return [
                    'key' => $key,
                    'name' => (string) $rows->last()->exercise_name,
                    'sessions' => $rows->count(),
                    'first' => (float) $loads->first(),
                    'last' => (float) $loads->last(),
                    'max' => (float) $loads->max(),
                    'lastOn' => CarbonImmutable::parse($rows->last()->performed_on),
                    'series' => array_values($loads->take(-self::POINTS)->all()),
                ];
            })
            ->sortByDesc('sessions')
            ->take($limit)
            ->values();
    }
}
