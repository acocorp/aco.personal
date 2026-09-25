<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->jsonb('primary_muscles')->default('[]');
            $table->jsonb('aux_muscles')->default('[]');
            $table->string('equipment')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'name']);
        });

        Schema::create('exercise_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('exercise_key');
            $table->string('alias', 80);
            $table->timestamps();

            $table->unique(['team_id', 'exercise_key', 'alias']);
            $table->index(['team_id', 'exercise_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_aliases');
        Schema::dropIfExists('custom_exercises');
    }
};
