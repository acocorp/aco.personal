<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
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

    public function down(): void {}
};
