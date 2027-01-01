<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if ($this->usesHistoricalCentralTables()) {
            return;
        }

        if (! Schema::hasColumn('galleries', 'is_locked')) {
            Schema::table('galleries', function (Blueprint $table): void {
                $table->boolean('is_locked')->default(false)->after('status');
                $table->json('theme')->nullable()->after('is_locked');
            });
        }

        if (! Schema::hasColumn('agency_watermark_settings', 'font_style')) {
            Schema::table('agency_watermark_settings', function (Blueprint $table): void {
                $table->string('font_style', 32)->nullable()->after('text');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE agency_watermark_settings ADD CONSTRAINT agency_watermark_settings_font_style_check CHECK (font_style IS NULL OR font_style IN ('sans', 'serif', 'bold', 'script', 'mono'))");
        }
    }

    public function down(): void
    {
        if ($this->usesHistoricalCentralTables()) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE agency_watermark_settings DROP CONSTRAINT IF EXISTS agency_watermark_settings_font_style_check');
        }

        if (Schema::hasColumn('agency_watermark_settings', 'font_style')) {
            Schema::table('agency_watermark_settings', function (Blueprint $table): void {
                $table->dropColumn('font_style');
            });
        }

        if (Schema::hasColumn('galleries', 'is_locked')) {
            Schema::table('galleries', function (Blueprint $table): void {
                $table->dropColumn(['is_locked', 'theme']);
            });
        }
    }

    private function usesHistoricalCentralTables(): bool
    {
        return DB::getDriverName() === 'pgsql' && Schema::hasTable('tenant_databases');
    }
};
