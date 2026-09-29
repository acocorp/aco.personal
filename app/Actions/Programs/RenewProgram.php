<?php

namespace App\Actions\Programs;

use App\Models\Program;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class RenewProgram
{
    public function __construct(private CopyWorkouts $copyWorkouts)
    {
        //
    }

    /**
     * Copy a program with all its workouts into a new phase for the same student.
     *
     * By default it goes at the end of the student's line, for the same length: the
     * day after the phase ending last, or today when none is on. Renewing early, or
     * renewing an old phase while another is on, makes it the next phase instead of
     * an overlap; renewing late never backdates. A start and end given win.
     */
    public function handle(
        Program $program,
        ?CarbonInterface $today = null,
        ?User $author = null,
        ?CarbonInterface $startsOn = null,
        ?CarbonInterface $endsOn = null,
    ): Program {
        $startsOn = $startsOn?->copy()->startOfDay() ?? $program->student->nextPhaseStartsOn($today);
        $custom = $endsOn !== null;
        $endsOn = $endsOn?->copy()->startOfDay() ?? $startsOn->copy()->addDays($program->lengthInDays() - 1);

        return DB::transaction(function () use ($program, $author, $startsOn, $endsOn, $custom) {
            $renewal = $program->student->programs()->create([
                'name' => $program->name,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'duration_days' => $custom ? null : $program->duration_days,
                'renewed_from_id' => $program->id,
                'user_id' => $author?->id,
            ]);

            $this->copyWorkouts->handle($program, $renewal);

            return $renewal;
        });
    }
}
