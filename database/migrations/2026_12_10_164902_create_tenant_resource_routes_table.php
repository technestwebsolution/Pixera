<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_resource_routes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->string('resource_kind', 40);
            $table->string('resource_hash', 64);
            $table->timestamp('created_at');
            $table->unique(['resource_kind', 'resource_hash']);
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->index('agency_id');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Active public resource routing requires reviewed forward recovery.');
    }
};
