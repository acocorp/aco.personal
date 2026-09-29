<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Phases made before authors were kept get the student's personal as their
     * author: the best guess there is, exact on a team with one personal. On a team
     * with more, a phase the owner created shows the personal instead.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE programs
            SET user_id = students.personal_id
            FROM students
            WHERE programs.student_id = students.id
              AND programs.user_id IS NULL
        SQL);
    }

    public function down(): void
    {
        // The guess cannot be told apart from an author kept since; nothing to undo.
    }
};
