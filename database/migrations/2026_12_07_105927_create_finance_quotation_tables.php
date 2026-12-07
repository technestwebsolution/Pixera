<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_quote_events', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $t->uuid('target_id');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('actor_name', 160);
            $t->string('event', 80);
            $t->json('changes');
            $t->timestampTz('created_at');
            $t->index(['agency_id', 'target_id', 'created_at']);
        });
        Schema::create('finance_quote_sequences', function (Blueprint $t): void {
            $t->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $t->unsignedInteger('year');
            $t->unsignedBigInteger('next_number');
            $t->primary(['agency_id', 'year']);
        });
        Schema::create('finance_quote_documents', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $t->string('kind', 20);
            $t->string('filename', 180);
            $t->string('path');
            $t->string('sha256', 64);
            $t->unsignedInteger('bytes');
            $t->unsignedInteger('pages');
            $t->json('inspection')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestampTz('created_at');
            $t->unique(['agency_id', 'id']);
        });
        Schema::create('finance_quotations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $t->uuid('client_id')->nullable();
            $t->uuid('lead_id')->nullable();
            $t->string('number', 32);
            $t->string('title', 180);
            $t->string('client_name', 180)->nullable();
            $t->string('contact_search', 512)->nullable();
            $t->string('currency', 3);
            $t->string('status', 16)->default('draft');
            $t->date('event_date')->nullable();
            $t->date('valid_until')->nullable();
            $t->json('definition');
            $t->json('totals');
            $t->bigInteger('total_minor');
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedInteger('issued_version')->default(0);
            $t->timestampTz('archived_at')->nullable();
            $t->uuid('request_key');
            $t->string('request_hash', 64);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['agency_id', 'id']);
            $t->unique(['agency_id', 'number']);
            $t->unique(['agency_id', 'request_key']);
            $t->foreign(['agency_id', 'client_id'])->references(['agency_id', 'id'])->on('crm_clients')->restrictOnDelete();
            $t->foreign(['agency_id', 'lead_id'])->references(['agency_id', 'id'])->on('crm_leads')->restrictOnDelete();
            foreach (['status', 'client_id', 'lead_id', 'created_at', 'event_date', 'valid_until'] as $c) {
                $t->index(['agency_id', 'archived_at', $c]);
            }
        });
        Schema::create('finance_quote_revisions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('agency_id');
            $t->uuid('quotation_id');
            $t->unsignedInteger('version');
            $t->json('snapshot');
            $t->uuid('document_id');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->timestampTz('issued_at');
            $t->foreign(['agency_id', 'quotation_id'])->references(['agency_id', 'id'])->on('finance_quotations')->restrictOnDelete();
            $t->foreign(['agency_id', 'document_id'])->references(['agency_id', 'id'])->on('finance_quote_documents')->restrictOnDelete();
            $t->unique(['quotation_id', 'version']);
        });
        Schema::create('finance_quote_templates', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $t->string('name', 120);
            $t->string('kind', 12);
            $t->json('definition');
            $t->unsignedInteger('revision')->default(1);
            $t->boolean('is_default')->default(false);
            $t->timestampTz('archived_at')->nullable();
            $t->timestampsTz();
            $t->unique(['agency_id', 'id']);
            $t->index(['agency_id', 'archived_at', 'kind']);
        });
        DB::statement('CREATE UNIQUE INDEX finance_one_default_quote_template ON finance_quote_templates (agency_id,kind) WHERE is_default = true AND archived_at IS NULL');
        Schema::create('finance_quote_template_versions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('agency_id');
            $t->uuid('template_id');
            $t->unsignedInteger('version');
            $t->json('definition');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->timestampTz('created_at');
            $t->foreign(['agency_id', 'template_id'])->references(['agency_id', 'id'])->on('finance_quote_templates')->restrictOnDelete();
            $t->unique(['template_id', 'version']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Quotation history requires reviewed recovery.');
    }
};
