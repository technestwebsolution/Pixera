<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_settings', function (Blueprint $table): void {
            $table->time('shift_start')->nullable();
            $table->time('shift_end')->nullable();
            $table->string('office_location', 200)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Attendance preference history requires reviewed recovery.');
    }
};
