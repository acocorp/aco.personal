<?php

namespace App\Actions\Programs;

use App\Models\Program;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class Renew
{
    public function __construct(private CopyWorkouts $copyWorkouts) {}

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
