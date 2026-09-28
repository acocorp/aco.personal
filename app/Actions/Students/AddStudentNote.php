<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\StudentNote;
use App\Models\User;

class AddStudentNote
{
    /**
     * A free-text note about the student, signed by its author. The body is encrypted at rest.
     */
    public function handle(User $author, Student $student, string $body): StudentNote
    {
        return $student->notes()->create([
            'author_id' => $author->id,
            'body' => trim($body),
        ]);
    }
}
