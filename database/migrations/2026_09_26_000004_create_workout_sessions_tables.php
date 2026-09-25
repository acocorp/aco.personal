<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workout_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('workout_label', 60);
            $table->date('performed_on');
            $table->string('status')->default('done');
            $table->unsignedTinyInteger('difficulty')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'performed_on']);
        });

        Schema::create('session_item_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workout_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('exercise_key');
            $table->string('exercise_name');
            $table->boolean('done')->default(true);
            $table->unsignedSmallInteger('sets_done')->nullable();
            $table->string('reps_done', 20)->nullable();
            $table->decimal('load_kg', 6, 2)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['exercise_key', 'workout_session_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_item_logs');
        Schema::dropIfExists('workout_sessions');
    }
};
