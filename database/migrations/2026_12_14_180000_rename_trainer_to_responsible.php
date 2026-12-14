<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['trainer_id']);
            $table->renameColumn('trainer_id', 'responsible_id');
            $table->renameIndex('students_team_id_trainer_id_index', 'students_team_id_responsible_id_index');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->unsignedBigInteger('responsible_id')->nullable()->change();
        });

        DB::update(<<<'SQL'
            UPDATE students
            SET responsible_id = NULL
            WHERE NOT EXISTS (
                SELECT 1 FROM team_members
                WHERE team_members.team_id = students.team_id
                  AND team_members.user_id = students.responsible_id
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE students
            ADD CONSTRAINT students_responsible_id_foreign
            FOREIGN KEY (team_id, responsible_id) REFERENCES team_members (team_id, user_id)
            ON DELETE SET NULL (responsible_id)
        SQL);

        $this->rename('trainer', 'responsible');
    }

    public function down(): void
    {
        $this->rename('responsible', 'trainer');

        DB::statement('ALTER TABLE students DROP CONSTRAINT students_responsible_id_foreign');

        DB::update(<<<'SQL'
            UPDATE students
            SET responsible_id = (
                SELECT user_id FROM team_members
                WHERE team_members.team_id = students.team_id
                  AND team_members.role = 'owner'
                LIMIT 1
            )
            WHERE responsible_id IS NULL
        SQL);

        Schema::table('students', function (Blueprint $table) {
            $table->unsignedBigInteger('responsible_id')->nullable(false)->change();
        });

        Schema::table('students', function (Blueprint $table) {
            $table->renameColumn('responsible_id', 'trainer_id');
            $table->renameIndex('students_team_id_responsible_id_index', 'students_team_id_trainer_id_index');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreign('trainer_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    private function rename(string $from, string $to): void
    {
        DB::table('task_rules')->where('assign_to', $from)->update(['assign_to' => $to]);

        Schema::table('task_rules', function (Blueprint $table) use ($to) {
            $table->string('assign_to', 16)->default($to)->change();
        });

        DB::update(<<<SQL
            UPDATE activity_log
            SET attribute_changes = (
                SELECT jsonb_object_agg(section, CASE
                    WHEN changes -> '{$from}_id' IS NOT NULL
                        THEN (changes - '{$from}_id') || jsonb_build_object('{$to}_id', changes -> '{$from}_id')
                    ELSE changes
                END)
                FROM jsonb_each(attribute_changes::jsonb) AS sections (section, changes)
            )::json
            WHERE subject_type = 'student'
              AND jsonb_typeof(attribute_changes::jsonb) = 'object'
              AND attribute_changes::text LIKE '%"{$from}_id"%'
        SQL);
    }
};
