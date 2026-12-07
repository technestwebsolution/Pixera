<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_leads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->string('name', 160);
            $table->string('phone', 32)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('event_name', 200)->nullable();
            $table->date('event_date')->nullable();
            $table->bigInteger('value_minor')->nullable();
            $table->string('currency', 3)->nullable();
            $table->uuid('source_id')->nullable();
            $table->string('source_name', 100)->nullable();
            $table->uuid('assigned_membership_id')->nullable();
            $table->string('assigned_name', 160)->nullable();
            $table->enum('stage', ['new', 'contacted', 'meeting', 'quoted', 'won', 'lost'])->default('new');
            $table->text('notes')->nullable();
            $table->text('outcome_reason')->nullable();
            $table->timestampTz('outcome_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['agency_id', 'id']);
            $table->unique(['agency_id', 'request_key']);
            $table->foreign(['agency_id', 'source_id'])->references(['agency_id', 'id'])->on('agency_master_items')->restrictOnDelete();
            $table->foreign(['agency_id', 'assigned_membership_id'])->references(['agency_id', 'id'])->on('agency_memberships')->restrictOnDelete();
            foreach (['stage', 'assigned_membership_id', 'source_id', 'event_date', 'phone', 'email', 'created_at'] as $column) {
                $table->index(['agency_id', 'archived_at', $column]);
            }
        });
        Schema::create('crm_lead_follow_ups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->uuid('lead_id');
            $table->date('due_date');
            $table->enum('status', ['active', 'completed', 'cancelled'])->default('active');
            $table->text('completion_note')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['agency_id', 'lead_id'])->references(['agency_id', 'id'])->on('crm_leads')->restrictOnDelete();
            $table->index(['agency_id', 'status', 'due_date']);
        });
        DB::statement("CREATE UNIQUE INDEX crm_one_active_follow_up ON crm_lead_follow_ups (agency_id, lead_id) WHERE status = 'active'");
        Schema::create('crm_lead_activities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->uuid('lead_id');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_name', 160);
            $table->string('event', 80);
            $table->text('message')->nullable();
            $table->timestampTz('created_at');
            $table->foreign(['agency_id', 'lead_id'])->references(['agency_id', 'id'])->on('crm_leads')->restrictOnDelete();
            $table->index(['agency_id', 'lead_id', 'created_at', 'id'], 'crm_activity_history');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE crm_leads ADD CONSTRAINT crm_lead_value_check CHECK ((value_minor IS NULL OR value_minor >= 0) AND (value_minor IS NULL OR currency IS NOT NULL) AND revision >= 1)');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('CRM lead history requires reviewed recovery.');
    }
};
