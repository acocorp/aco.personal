<?php

namespace App\Actions\Programs;

use App\Models\Program;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CreateProgram
{
    /**
     * Create a program valid until a date, or for a number of days, with an empty workout A.
     *
     * @param  array{name: string, startsOn: string, validity: 'date'|'days', endsOn?: ?string, days?: ?int}  $data
     */
    public function handle(Student $student, array $data): Program
    {
        $startsOn = Carbon::parse($data['startsOn'])->startOfDay();

        $days = (int) ($data['days'] ?? 0);

        [$endsOn, $duration] = $data['validity'] === 'days'
            ? [$startsOn->copy()->addDays($days - 1), $days]
            : [Carbon::parse((string) ($data['endsOn'] ?? ''))->startOfDay(), null];

        return DB::transaction(function () use ($student, $data, $startsOn, $endsOn, $duration) {
            $program = $student->programs()->create([
                'name' => $data['name'],
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'duration_days' => $duration,
            ]);

            $program->workouts()->create(['label' => 'A', 'position' => 0]);

            return $program;
        });
    }
}
