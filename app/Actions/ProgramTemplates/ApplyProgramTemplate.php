<?php

namespace App\Actions\ProgramTemplates;

use App\Actions\Programs\CopyWorkouts;
use App\Actions\Programs\CreateProgram;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ApplyProgramTemplate
{
    public function __construct(
        private CreateProgram $createProgram,
        private CopyWorkouts $copyWorkouts,
    ) {
        //
    }

    /**
     * Create a new phase for the student from the template: its name, the period
     * the personal picked, and a copy of every workout and exercise. The phase is
     * independent from then on; the template does not follow it, nor it the template.
     */
    public function handle(ProgramTemplate $template, Student $student, string $startsOn, string $endsOn, ?User $author = null): Program
    {
        if ($template->team_id !== $student->team_id) {
            throw new InvalidArgumentException('Program template belongs to another team.');
        }

        return DB::transaction(function () use ($template, $student, $startsOn, $endsOn, $author) {
            $program = $this->createProgram->handle($student, [
                'name' => $template->name,
                'startsOn' => $startsOn,
                'validity' => 'date',
                'endsOn' => $endsOn,
                'templateId' => $template->id,
            ], $author);

            $this->copyWorkouts->handle($template, $program);

            return $program;
        });
    }
}
