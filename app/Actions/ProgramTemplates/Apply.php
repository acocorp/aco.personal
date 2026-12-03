<?php

namespace App\Actions\ProgramTemplates;

use App\Actions\Programs\CopyWorkouts;
use App\Actions\Programs\Create;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class Apply
{
    public function __construct(
        private Create $createProgram,
        private CopyWorkouts $copyWorkouts,
    ) {}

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
