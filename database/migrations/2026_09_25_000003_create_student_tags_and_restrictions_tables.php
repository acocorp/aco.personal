<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->timestamps();

            $table->unique(['student_id', 'name']);
        });

        Schema::create('student_restrictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('target_type');
            $table->string('target_slug');
            $table->string('target_name');
            $table->string('severity');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'target_type', 'target_slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_restrictions');
        Schema::dropIfExists('student_tags');
    }
};
