<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\StudentNote;
use App\Models\User;

class AddNote
{
    public function handle(User $author, Student $student, string $body): StudentNote
    {
        return $student->notes()->create([
            'author_id' => $author->id,
            'body' => trim($body),
        ]);
    }
}
