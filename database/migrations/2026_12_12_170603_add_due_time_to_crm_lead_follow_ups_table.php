<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if ($this->usesHistoricalCentralTables()) {
            return;
        }

        Schema::table('crm_lead_follow_ups', function (Blueprint $table): void {
            $table->time('due_time')->nullable()->after('due_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if ($this->usesHistoricalCentralTables()) {
            return;
        }

        Schema::table('crm_lead_follow_ups', function (Blueprint $table): void {
            $table->dropColumn('due_time');
        });
    }

    private function usesHistoricalCentralTables(): bool
    {
        return DB::getDriverName() === 'pgsql' && Schema::hasTable('tenant_databases');
    }
};
