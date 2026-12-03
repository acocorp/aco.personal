<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->boolean('whatsapp')->default(true)->after('phone_digits');
            $table->string('email')->nullable()->index()->after('whatsapp');
        });

        Schema::table('team_members', function (Blueprint $table) {
            $table->dropUnique(['signup_code']);
            $table->dropColumn('signup_code');
        });
    }

    public function down(): void
    {
        Schema::table('team_members', function (Blueprint $table) {
            $table->string('signup_code', 16)->nullable()->unique();
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->dropColumn(['whatsapp', 'email']);
        });
    }
};
