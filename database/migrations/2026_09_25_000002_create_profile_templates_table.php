<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->jsonb('tags')->default('[]');
            $table->timestamps();

            $table->unique(['team_id', 'name']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('profile_template_id')->nullable()->after('personal_id')
                ->constrained('profile_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('profile_template_id');
        });

        Schema::dropIfExists('profile_templates');
    }
};
