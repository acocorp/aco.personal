<?php

namespace App\Actions\Exercises;

use App\Models\SessionItemLog;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class SummarizeExerciseUsage
{
    /**
     * How many times the team's students did each exercise, and when they last
     * did it, keyed by exercise key. Skipped exercises do not count.
     *
     * @return Collection<string, array{uses: int, last: CarbonImmutable}>
     */
    public function handle(): Collection
    {
        return SessionItemLog::query()
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_item_logs.workout_session_id')
            // The student query carries the team scope, so other teams' sessions stay out.
            ->whereIn('workout_sessions.student_id', Student::query()->select('id'))
            ->where('session_item_logs.done', true)
            ->groupBy('session_item_logs.exercise_key')
            ->selectRaw('session_item_logs.exercise_key, count(*) as uses, max(workout_sessions.performed_on) as last_on')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [$row->exercise_key => [
                'uses' => (int) $row->uses,
                'last' => CarbonImmutable::parse($row->last_on),
            ]]);
    }
}
