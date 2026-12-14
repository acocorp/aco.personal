<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('recovery_saved_at')->nullable()->after('two_factor_confirmed_at');
            $table->timestamp('onboarded_at')->nullable()->after('recovery_saved_at');
        });

        DB::table('users')->update(['onboarded_at' => now()]);
        DB::table('users')->whereNotNull('two_factor_confirmed_at')->update(['recovery_saved_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['recovery_saved_at', 'onboarded_at']);
        });
    }
};
