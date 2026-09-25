<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('renewed_from_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'ends_on']);
        });

        Schema::create('workouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->string('label', 3);
            $table->string('name')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['program_id', 'label']);
        });

        Schema::create('workout_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_id')->constrained()->cascadeOnDelete();
            $table->string('exercise_key');
            $table->jsonb('snapshot');
            $table->unsignedSmallInteger('sets')->default(3);
            $table->string('reps', 20)->nullable();
            $table->string('load', 30)->nullable();
            $table->unsignedSmallInteger('rest_seconds')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['workout_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_items');
        Schema::dropIfExists('workouts');
        Schema::dropIfExists('programs');
    }
};
