<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->rename('personal', 'trainer');
    }

    public function down(): void
    {
        $this->rename('trainer', 'personal');
    }

    private function rename(string $from, string $to): void
    {
        Schema::table('students', function (Blueprint $table) use ($from, $to) {
            $table->renameColumn("{$from}_id", "{$to}_id");
            $table->renameIndex("students_team_id_{$from}_id_index", "students_team_id_{$to}_id_index");
        });
        DB::statement("ALTER TABLE students RENAME CONSTRAINT students_{$from}_id_foreign TO students_{$to}_id_foreign");

        Schema::table('appointments', function (Blueprint $table) use ($from, $to) {
            $table->renameColumn("{$from}_id", "{$to}_id");
            $table->renameIndex("appointments_{$from}_id_starts_at_index", "appointments_{$to}_id_starts_at_index");
        });
        DB::statement("ALTER TABLE appointments RENAME CONSTRAINT appointments_{$from}_id_foreign TO appointments_{$to}_id_foreign");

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
            WHERE jsonb_typeof(attribute_changes::jsonb) = 'object'
              AND attribute_changes::text LIKE '%"{$from}_id"%'
        SQL);
    }
};
