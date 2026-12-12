<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bookings owns engagements, scheduled events and their operational history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_sequences', function (Blueprint $table): void {
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->unsignedInteger('year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->primary(['agency_id', 'year']);
        });
        Schema::create('booking_projects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->string('number', 40);
            $table->string('title', 200);
            $table->uuid('client_id')->nullable();
            $table->uuid('lead_id')->nullable();
            $table->string('status', 32)->default('draft');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('location', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('currency', 3)->nullable();
            $table->decimal('agreed_value', 18, 2)->nullable();
            $table->json('commercial_snapshot')->nullable();
            $table->uuid('quotation_id')->nullable();
            $table->unsignedInteger('quotation_revision')->nullable();
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->unsignedInteger('revision')->default(1);
            $table->timestampTz('archived_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['agency_id', 'id']);
            $table->unique(['agency_id', 'number']);
            $table->unique(['agency_id', 'request_key']);
            $table->unique(['agency_id', 'quotation_id', 'quotation_revision'], 'booking_quotation_conversion_unique');
            $table->foreign(['agency_id', 'client_id'])->references(['agency_id', 'id'])->on('crm_clients')->restrictOnDelete();
            $table->foreign(['agency_id', 'lead_id'])->references(['agency_id', 'id'])->on('crm_leads')->restrictOnDelete();
            $table->index(['agency_id', 'archived_at', 'status', 'created_at']);
        });
        Schema::create('booking_events', function (Blueprint $table): void {
            $this->projectChild($table);
            $table->string('title', 200);
            $table->string('status', 32)->default('draft');
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->string('timezone', 64);
            $table->string('venue', 250)->nullable();
            $table->text('address')->nullable();
            $table->text('instructions')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestampsTz();
            $table->unique(['agency_id', 'id']);
            $table->index(['agency_id', 'status', 'starts_at', 'ends_at']);
        });
        Schema::create('booking_requirements', function (Blueprint $table): void {
            $this->eventChild($table);
            $table->string('role', 150);
            $table->unsignedSmallInteger('quantity');
            $table->text('instructions')->nullable();
            $table->unique(['agency_id', 'event_id', 'role']);
        });
        Schema::create('booking_assignments', function (Blueprint $table): void {
            $this->eventChild($table);
            $table->uuid('membership_id');
            $table->string('role', 150);
            $table->timestampTz('removed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->foreign(['agency_id', 'membership_id'])->references(['agency_id', 'id'])->on('agency_memberships')->restrictOnDelete();
            $table->index(['agency_id', 'membership_id', 'removed_at']);
        });
        Schema::create('booking_deliverables', function (Blueprint $table): void {
            $this->projectChild($table);
            $table->uuid('event_id')->nullable();
            $table->string('title', 200);
            $table->string('status', 32)->default('pending');
            $table->date('due_date')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->text('description')->nullable();
            $table->timestampsTz();
            $table->index(['agency_id', 'status', 'due_date']);
        });
        Schema::create('booking_notes', function (Blueprint $table): void {
            $this->projectChild($table);
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('content');
            $table->timestampTz('archived_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestampsTz();
        });
    }

    private function projectChild(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->uuid('agency_id');
        $table->uuid('project_id');
        $table->foreign(['agency_id', 'project_id'])->references(['agency_id', 'id'])->on('booking_projects')->restrictOnDelete();
    }

    private function eventChild(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->uuid('agency_id');
        $table->uuid('event_id');
        $table->foreign(['agency_id', 'event_id'])->references(['agency_id', 'id'])->on('booking_events')->restrictOnDelete();
    }

    public function down(): void
    {
        throw new RuntimeException('Bookings history requires reviewed recovery; use a forward correction.');
    }
};
