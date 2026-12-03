<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('students')->where('status', 'invited')->update(['status' => 'active']);
        DB::table('share_links')->where('shareable_type', 'student')->delete();
    }

    public function down(): void {}
};
