<?php

namespace App\Actions\ProfileTemplates;

use App\Models\ProfileTemplate;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ApplyProfileTemplate
{
    /**
     * Link the student to the profile and copy its tags. Existing tags are kept,
     * and later edits to the profile do not touch the student.
     */
    public function handle(Student $student, ProfileTemplate $template): void
    {
        if ($template->team_id !== $student->team_id) {
            throw new InvalidArgumentException('Profile template belongs to another team.');
        }

        DB::transaction(function () use ($student, $template) {
            $student->update(['profile_template_id' => $template->id]);

            foreach ($template->tags as $tag) {
                $student->tags()->firstOrCreate(['name' => StudentTagName::normalize($tag)]);
            }
        });
    }
}
