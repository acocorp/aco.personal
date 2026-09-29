<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who created, applied or renewed a phase, and the schedule it came from, both
     * empty for phases made before. The schedule has no foreign key on purpose: once
     * it is deleted, the phase still says it was applied from one.
     */
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('renewed_from_id')->constrained()->nullOnDelete();
            $table->unsignedBigInteger('program_template_id')->nullable()->after('user_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn('program_template_id');
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
