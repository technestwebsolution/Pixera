<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_clients', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $t->string('name', 150);
            $t->string('phone', 32)->nullable();
            $t->string('email', 254)->nullable();
            $t->string('city', 120)->nullable();
            $t->text('notes')->nullable();
            $t->timestampTz('archived_at')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->uuid('request_key');
            $t->string('request_hash', 64);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['agency_id', 'id']);
            $t->unique(['agency_id', 'request_key']);
            foreach (['name', 'phone', 'email', 'city', 'created_at'] as $c) {
                $t->index(['agency_id', 'archived_at', $c]);
            }
        });
        Schema::create('crm_client_activities', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('agency_id');
            $t->uuid('client_id');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('event', 80);
            $t->timestampTz('created_at');
            $t->foreign(['agency_id', 'client_id'])->references(['agency_id', 'id'])->on('crm_clients')->restrictOnDelete();
            $t->index(['agency_id', 'client_id', 'created_at']);
        });
        Schema::table('crm_leads', function (Blueprint $t): void {
            $t->uuid('client_id')->nullable();
            $t->foreign(['agency_id', 'client_id'])->references(['agency_id', 'id'])->on('crm_clients')->restrictOnDelete();
            $t->index(['agency_id', 'client_id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Client history requires reviewed recovery.');
    }
};
