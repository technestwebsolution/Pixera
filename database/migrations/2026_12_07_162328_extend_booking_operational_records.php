<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_projects', function (Blueprint $table): void {
            $table->text('internal_notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->string('event_type', 150)->nullable();
            $table->foreign(['agency_id', 'quotation_id'])->references(['agency_id', 'id'])->on('finance_quotations')->restrictOnDelete();
        });
        Schema::table('booking_events', function (Blueprint $table): void {
            $table->string('event_type', 150)->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->unique(['agency_id', 'project_id', 'id'], 'booking_event_parent_unique');
        });
        Schema::table('booking_deliverables', function (Blueprint $table): void {
            $table->string('type', 150)->nullable();
            $table->uuid('responsible_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreign(['agency_id', 'responsible_id'])->references(['agency_id', 'id'])->on('agency_memberships')->restrictOnDelete();
            $table->foreign(['agency_id', 'project_id', 'event_id'])->references(['agency_id', 'project_id', 'id'])->on('booking_events')->restrictOnDelete();
        });
        Schema::create('booking_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('project_id');
            $table->string('label', 200);
            $table->string('path', 500);
            $table->string('mime', 100);
            $table->unsignedBigInteger('bytes');
            $table->string('checksum', 64);
            $table->unsignedInteger('revision')->default(1);
            $table->timestampTz('archived_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->foreign(['agency_id', 'project_id'])->references(['agency_id', 'id'])->on('booking_projects')->restrictOnDelete();
            $table->index(['agency_id', 'project_id', 'archived_at']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Operational history requires reviewed forward recovery.');
    }
};
