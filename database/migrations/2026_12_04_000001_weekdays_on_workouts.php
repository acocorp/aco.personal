<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->jsonb('weekdays')->default('[]')->after('name');
        });

        DB::statement('UPDATE workouts SET weekdays = jsonb_build_array(weekday) WHERE weekday IS NOT NULL');

        Schema::table('workouts', function (Blueprint $table) {
            $table->dropColumn('weekday');
        });
    }

    public function down(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->unsignedTinyInteger('weekday')->nullable()->after('name');
        });

        DB::statement('UPDATE workouts SET weekday = (weekdays->>0)::smallint WHERE jsonb_array_length(weekdays) > 0');

        Schema::table('workouts', function (Blueprint $table) {
            $table->dropColumn('weekdays');
        });
    }
};
