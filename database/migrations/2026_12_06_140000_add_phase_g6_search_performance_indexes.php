<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('face_search_sessions', function (Blueprint $table): void {
            $table->index(
                ['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'lifecycle_generation', 'completed_at'],
                'face_search_sessions_latest_auth_idx',
            );
        });

        Schema::table('face_search_matches', function (Blueprint $table): void {
            $table->index(
                ['agency_id', 'gallery_id', 'search_session_id', 'rank_order', 'id'],
                'face_search_matches_rank_fetch_idx',
            );
        });

        Schema::table('face_asset_index_states', function (Blueprint $table): void {
            $table->index(
                ['agency_id', 'gallery_id', 'gallery_asset_id', 'status', 'asset_version'],
                'face_asset_index_states_excl_lookup_idx',
            );
            $table->index(
                ['agency_id', 'collection_id', 'index_generation', 'status', 'provider_photo_id'],
                'face_asset_index_states_col_photo_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('face_asset_index_states', function (Blueprint $table): void {
            $table->dropIndex('face_asset_index_states_col_photo_idx');
            $table->dropIndex('face_asset_index_states_excl_lookup_idx');
        });

        Schema::table('face_search_matches', function (Blueprint $table): void {
            $table->dropIndex('face_search_matches_rank_fetch_idx');
        });

        Schema::table('face_search_sessions', function (Blueprint $table): void {
            $table->dropIndex('face_search_sessions_latest_auth_idx');
        });
    }
};
