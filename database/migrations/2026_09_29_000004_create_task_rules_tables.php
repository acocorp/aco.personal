<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Automations: a team's rules that open a task when something in the system
     * calls for it (a phase ending, a student absent) and close it once that is
     * over. A match is a rule meeting one subject (a phase, a student, a workout,
     * a session): while it lasts, no second task opens for it, even if the first
     * was done by hand; when it ends, the match goes, and the next time the
     * condition comes back a new task opens.
     */
    public function up(): void
    {
        Schema::create('task_rules', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('trigger', 40);
            $table->jsonb('params')->default('{}');
            $table->string('title', 160);
            $table->text('description');
            $table->unsignedSmallInteger('priority')->default(2);
            $table->string('assign_to', 16)->default('personal');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('due_in_days')->nullable();
            $table->boolean('enabled')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'enabled']);
        });

        Schema::create('task_rule_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_rule_id')->constrained()->cascadeOnDelete();
            $table->string('subject_key', 64);
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['task_rule_id', 'subject_key']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('task_rule_id')->nullable()->after('recurred_from_id')->constrained()->nullOnDelete();
            $table->boolean('resolved_automatically')->default(false)->after('completed_by');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('task_rule_id');
            $table->dropColumn('resolved_automatically');
        });

        Schema::dropIfExists('task_rule_matches');
        Schema::dropIfExists('task_rules');
    }
};
