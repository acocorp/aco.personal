<?php

namespace App\Actions\Programs;

use App\Models\Program;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class RenewProgram
{
    public function __construct(private CopyWorkouts $copyWorkouts)
    {
        //
    }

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

            $this->copyWorkouts->handle($program, $renewal);

            return $renewal;
        });
    }
}
