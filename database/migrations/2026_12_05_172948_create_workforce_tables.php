<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_attendance', function (Blueprint $table): void {
            $this->memberRecord($table, false);
            $table->primary(['agency_id', 'membership_id', 'id']);
            $table->date('local_date');
            $table->timestampTz('checked_in_at');
            $table->timestampTz('checked_out_at')->nullable();
            $table->string('timezone', 100);
            $table->string('location', 200);
            $table->time('shift_start')->nullable();
            $table->time('shift_end')->nullable();
            $table->unique(['agency_id', 'membership_id', 'local_date'], 'workforce_attendance_one_per_day');
            $table->index(['agency_id', 'local_date']);
        });
        DB::statement('CREATE UNIQUE INDEX workforce_one_open_session ON workforce_attendance (agency_id, membership_id) WHERE checked_out_at IS NULL');

        Schema::create('workforce_leave', function (Blueprint $table): void {
            $this->memberRecord($table);
            $table->date('from_date');
            $table->date('to_date');
            $table->uuid('leave_type_id');
            $table->string('leave_type', 100);
            $table->string('reason', 1000);
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled']);
            $table->unsignedInteger('revision')->default(1);
            $table->foreign(['agency_id', 'leave_type_id'], 'workforce_leave_type_fk')
                ->references(['agency_id', 'id'])->on('agency_master_items')->restrictOnDelete();
            $table->index(['agency_id', 'membership_id', 'from_date', 'to_date']);
        });
        Schema::create('workforce_holidays', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->date('date');
            $table->string('name', 120);
            $table->unsignedInteger('revision')->default(1);
            $table->timestampTz('archived_at')->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX workforce_one_active_holiday ON workforce_holidays (agency_id, date) WHERE archived_at IS NULL');
    }

    private function memberRecord(Blueprint $table, bool $primary = true): void
    {
        $id = $table->uuid('id');
        if ($primary) {
            $id->primary();
        }
        $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
        $table->uuid('membership_id');
        $table->foreign(['agency_id', 'membership_id'], $table->getTable().'_member_fk')
            ->references(['agency_id', 'id'])->on('agency_memberships')->restrictOnDelete();
    }

    public function down(): void
    {
        throw new RuntimeException('Workforce history requires reviewed recovery.');
    }
};
