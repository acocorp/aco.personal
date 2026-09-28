<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Public read-only links to a program template or one of its workouts. The URL
     * carries a random token; the lookup goes by its SHA-256 hash, and the token
     * itself is kept encrypted only so the link can be copied again. A link lives
     * for a day, then stops opening; sharing again issues a new one.
     */
    public function up(): void
    {
        Schema::create('share_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->morphs('shareable');
            $table->char('token_hash', 64)->unique();
            $table->text('token');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_links');
    }
};
