<?php

use App\Actions\Tasks\CreateRules;
use App\Models\Team;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Team::query()->each(fn (Team $team) => app(CreateRules::class)->handle($team));
    }

    public function down(): void {}
};
