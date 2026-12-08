<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('galleries', 'event_date')) {
            Schema::table('galleries', function (Blueprint $table): void {
                $table->date('event_date')->nullable()->after('title');
            });
        }

        if (! Schema::hasColumn('gallery_grants', 'share_reference')) {
            Schema::table('gallery_grants', function (Blueprint $table): void {
                $table->string('share_reference', 64)->nullable()->unique()->after('allowed_mode');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('gallery_grants', 'share_reference')) {
            Schema::table('gallery_grants', function (Blueprint $table): void {
                $table->dropUnique(['share_reference']);
                $table->dropColumn('share_reference');
            });
        }

        if (Schema::hasColumn('galleries', 'event_date')) {
            Schema::table('galleries', function (Blueprint $table): void {
                $table->dropColumn('event_date');
            });
        }
    }
};
