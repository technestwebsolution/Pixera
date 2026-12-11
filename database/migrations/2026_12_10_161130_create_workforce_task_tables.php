<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('Tasks schema belongs in dedicated tenant migrations; this root bootstrap is testing-only.');
        }
        DB::unprepared(require database_path('tenant-migrations/0004_tasks.php'));
    }

    public function down(): void
    {
        throw new RuntimeException('Posted financial history must not be dropped. Use a reviewed forward repair.');
    }
};
