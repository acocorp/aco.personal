<?php

namespace App\Actions\Sessions;

use App\Enums\Weekday;
use App\Models\Program;
use App\Models\Workout;
use Carbon\CarbonInterface;

class SuggestWorkout
{
    public function handle(Program $program, ?CarbonInterface $on = null): ?Workout
    {
        $workouts = $program->workouts()->get();

        if ($workouts->isEmpty()) {
            return null;
        }

        $day = Weekday::from(($on ?? now())->dayOfWeekIso);
        $planned = $workouts->first(fn (Workout $workout) => $workout->plannedOn($day));

        if ($planned !== null) {
            return $planned;
        }

        $lastId = $program->student?->sessions()->whereIn('workout_id', $workouts->pluck('id'))->value('workout_id');
        $index = $workouts->search(fn (Workout $workout) => $workout->id === $lastId);

        return $index === false ? $workouts->first() : $workouts->get(($index + 1) % $workouts->count());
    }
}
