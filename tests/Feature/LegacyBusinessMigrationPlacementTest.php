<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('legacy business migrations leave PostgreSQL central tables untouched', function (): void {
    Schema::shouldReceive('hasTable')->with('tenant_databases')->times(4)->andReturn(true);
    DB::shouldReceive('getDriverName')->times(4)->andReturn('pgsql');

    foreach ([
        '2026_12_12_170603_add_due_time_to_crm_lead_follow_ups_table.php',
        '2026_12_31_120000_add_gallery_lock_theme_and_watermark_font.php',
    ] as $file) {
        $migration = require database_path('migrations/'.$file);
        $migration->up();
        $migration->down();
    }
});
