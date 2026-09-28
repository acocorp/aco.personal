<?php

namespace App\Actions\Programs;

use App\Models\Program;
use App\Models\Student;
use Illuminate\Support\Carbon;

class CreateProgram
{
    /**
     * Create a program (phase) valid until a date, or for a number of days. It starts
     * with no workouts: the personal adds and names them.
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

        return $student->programs()->create([
            'name' => $data['name'],
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'duration_days' => $duration,
        ]);
    }
}
