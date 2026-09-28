<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A program template (Cronograma) is a reusable phase for the team. Its workouts
     * and exercises live in the same workouts and workout_items tables as a student's
     * phase: a workout belongs to exactly one of a program or a template.
     */
    public function up(): void
    {
        Schema::create('program_templates', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_weeks')->default(4);
            $table->jsonb('tags')->default('[]');
            $table->timestamps();

            $table->index(['team_id', 'updated_at']);
        });

        Schema::table('workouts', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->change();
            $table->foreignId('program_template_id')->nullable()->after('program_id')
                ->constrained()->cascadeOnDelete();

            $table->unique(['program_template_id', 'label']);
        });

        DB::statement('ALTER TABLE workouts ADD CONSTRAINT workouts_one_owner CHECK ((program_id IS NULL) <> (program_template_id IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE workouts DROP CONSTRAINT workouts_one_owner');
        DB::table('workouts')->whereNotNull('program_template_id')->delete();

        Schema::table('workouts', function (Blueprint $table) {
            $table->dropUnique(['program_template_id', 'label']);
            $table->dropConstrainedForeignId('program_template_id');
            $table->foreignId('program_id')->nullable(false)->change();
        });

        Schema::dropIfExists('program_templates');
    }
};
