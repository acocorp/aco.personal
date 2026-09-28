<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            // ISO weekday, 1 = Monday ... 7 = Sunday; null means any day.
            $table->unsignedTinyInteger('weekday')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->dropColumn('weekday');
        });
    }
};
