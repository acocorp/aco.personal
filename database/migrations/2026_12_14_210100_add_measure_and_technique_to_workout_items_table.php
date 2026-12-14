<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_items', function (Blueprint $table) {
            $table->string('measure', 10)->default('reps');
            $table->unsignedSmallInteger('seconds')->nullable();
            $table->foreignId('technique_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('workout_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('technique_id');
            $table->dropColumn(['measure', 'seconds']);
        });
    }
};
