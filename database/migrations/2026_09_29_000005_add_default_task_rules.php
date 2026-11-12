<?php

use App\Actions\Tasks\CreateDefaultTaskRules;
use App\Models\Team;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Teams made before automations get the same rules a new team gets.
     */
    public function up(): void
    {
        Team::query()->each(fn (Team $team) => app(CreateDefaultTaskRules::class)->handle($team));
    }

    public function down(): void
    {
        // Rules may have been changed since; they are dropped with their table.
    }
};
