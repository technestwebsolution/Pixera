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
        Schema::create('face_sandbox_run_budgets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('run_id', 128);
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->string('external_collection_id', 128);
            $table->unsignedInteger('indexing_calls')->default(0);
            $table->unsignedInteger('search_calls')->default(0);
            $table->unsignedInteger('credits_reserved')->default(0);
            $table->unsignedInteger('max_indexing_calls')->default(10);
            $table->unsignedInteger('max_search_calls')->default(5);
            $table->unsignedInteger('max_credits')->default(1395);
            $table->timestamp('last_reserved_at')->nullable();
            $table->timestamps();

            $table->unique('run_id', 'face_sandbox_run_budgets_run_id_unique');
            $table->index(['agency_id', 'gallery_id'], 'face_sandbox_run_budgets_scope_idx');
            $table->foreign('agency_id', 'face_sandbox_run_budgets_agency_fk')
                ->references('id')
                ->on('agencies')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'gallery_id'], 'face_sandbox_run_budgets_gallery_fk')
                ->references(['agency_id', 'id'])
                ->on('galleries')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE face_sandbox_run_budgets ADD CONSTRAINT face_sandbox_run_budgets_idx_chk CHECK (indexing_calls >= 0 AND max_indexing_calls >= 0 AND max_indexing_calls <= 10 AND indexing_calls <= max_indexing_calls)');
            DB::statement('ALTER TABLE face_sandbox_run_budgets ADD CONSTRAINT face_sandbox_run_budgets_srch_chk CHECK (search_calls >= 0 AND max_search_calls >= 0 AND max_search_calls <= 5 AND search_calls <= max_search_calls)');
            DB::statement('ALTER TABLE face_sandbox_run_budgets ADD CONSTRAINT face_sandbox_run_budgets_credits_chk CHECK (credits_reserved >= 0 AND max_credits >= 0 AND max_credits <= 1395 AND credits_reserved <= max_credits)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE face_sandbox_run_budgets DROP CONSTRAINT IF EXISTS face_sandbox_run_budgets_credits_chk');
            DB::statement('ALTER TABLE face_sandbox_run_budgets DROP CONSTRAINT IF EXISTS face_sandbox_run_budgets_srch_chk');
            DB::statement('ALTER TABLE face_sandbox_run_budgets DROP CONSTRAINT IF EXISTS face_sandbox_run_budgets_idx_chk');
        }

        Schema::dropIfExists('face_sandbox_run_budgets');
    }
};
