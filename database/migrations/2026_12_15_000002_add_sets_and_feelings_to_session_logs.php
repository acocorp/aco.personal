<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->boolean('by_client')->default(false);
            $table->unsignedInteger('duration')->nullable();
        });

        Schema::table('session_item_logs', function (Blueprint $table) {
            $table->string('feeling', 10)->nullable();
            $table->text('note')->nullable();
        });

        Schema::create('session_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_item_log_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->decimal('load_kg', 6, 2)->nullable();
            $table->unsignedSmallInteger('reps')->nullable();
            $table->unsignedSmallInteger('seconds')->nullable();

            $table->index(['session_item_log_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_sets');

        Schema::table('session_item_logs', function (Blueprint $table) {
            $table->dropColumn(['feeling', 'note']);
        });

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropColumn(['by_client', 'duration']);
        });
    }
};
