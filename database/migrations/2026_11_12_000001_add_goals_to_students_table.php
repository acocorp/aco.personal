<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The goals a student ticked (App\Enums\StudentGoal values), beside the free-text goal.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->jsonb('goals')->default('[]')->after('goal');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('goals');
        });
    }
};
