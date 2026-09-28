<?php

namespace App\Actions\Programs;

use App\Models\Program;
use App\Models\Workout;
use App\Models\WorkoutItem;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class RenewProgram
{
    /**
     * Copy a program with all its workouts into a new period of the same length.
     *
     * The copy starts the day after the original ends, or today if it already
     * expired, so renewing early never overlaps and renewing late never backdates.
     */
    public function handle(Program $program, ?CarbonInterface $today = null): Program
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $startsOn = $program->ends_on->copy()->addDay()->max($today);
        $length = $program->lengthInDays();

        return DB::transaction(function () use ($program, $startsOn, $length) {
            $renewal = $program->student->programs()->create([
                'name' => $program->name,
                'starts_on' => $startsOn,
                'ends_on' => $startsOn->copy()->addDays($length - 1),
                'duration_days' => $program->duration_days,
                'renewed_from_id' => $program->id,
            ]);

            $program->workouts()->with('items')->get()->each(function (Workout $workout) use ($renewal) {
                $copy = $renewal->workouts()->create($workout->only(['label', 'name', 'weekday', 'position']));

                $copy->items()->createMany($workout->items->map(fn (WorkoutItem $item) => $item->only([
                    'exercise_key', 'snapshot', 'sets', 'reps', 'load', 'rest_seconds', 'notes', 'position',
                ]))->all());
            });

            return $renewal;
        });
    }
}
