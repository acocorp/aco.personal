<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercise_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('exercise_key');
            $table->timestamps();

            $table->unique(['team_id', 'user_id', 'exercise_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_favorites');
    }
};
