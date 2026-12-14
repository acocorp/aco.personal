<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->rename('student', 'client');
    }

    public function down(): void
    {
        $this->rename('client', 'student');
    }

    private function rename(string $from, string $to): void
    {
        $swap = fn (string $name) => str_replace($from, $to, $name);
        $tables = ["{$from}s", "{$from}_tags", "{$from}_restrictions", "{$from}_notes"];

        foreach ($tables as $table) {
            Schema::rename($table, $swap($table));
        }

        $referencing = collect(DB::select(
            'SELECT table_name FROM information_schema.columns WHERE table_schema = current_schema() AND column_name = ?',
            ["{$from}_id"],
        ))->pluck('table_name');

        foreach ($referencing as $table) {
            DB::statement("ALTER TABLE \"{$table}\" RENAME COLUMN \"{$from}_id\" TO \"{$to}_id\"");
        }

        $owners = $referencing->concat(array_map($swap, $tables))->unique()->values()->all();
        $in = implode(', ', array_fill(0, count($owners), '?'));

        $constraints = DB::select(
            "SELECT c.conname AS name, t.relname AS owner FROM pg_constraint c JOIN pg_class t ON t.oid = c.conrelid WHERE t.relname IN ({$in}) AND c.conname LIKE ?",
            [...$owners, "%{$from}%"],
        );

        foreach ($constraints as $constraint) {
            DB::statement("ALTER TABLE \"{$constraint->owner}\" RENAME CONSTRAINT \"{$constraint->name}\" TO \"{$swap($constraint->name)}\"");
        }

        $indexes = DB::select(
            "SELECT indexname AS name FROM pg_indexes WHERE schemaname = current_schema() AND tablename IN ({$in}) AND indexname LIKE ?",
            [...$owners, "%{$from}%"],
        );

        foreach ($indexes as $index) {
            DB::statement("ALTER INDEX \"{$index->name}\" RENAME TO \"{$swap($index->name)}\"");
        }

        $sequences = DB::select(
            'SELECT sequence_name AS name FROM information_schema.sequences WHERE sequence_schema = current_schema() AND sequence_name LIKE ?',
            ["{$from}%"],
        );

        foreach ($sequences as $sequence) {
            DB::statement("ALTER SEQUENCE \"{$sequence->name}\" RENAME TO \"{$swap($sequence->name)}\"");
        }

        DB::table('activity_log')->where('subject_type', $from)->update(['subject_type' => $to]);
        DB::table('activity_log')->where('causer_type', $from)->update(['causer_type' => $to]);
        DB::table('share_links')->where('shareable_type', $from)->update(['shareable_type' => $to]);
    }
};
