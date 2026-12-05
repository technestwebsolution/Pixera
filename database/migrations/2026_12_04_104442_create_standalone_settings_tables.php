<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_settings', function (Blueprint $table) {
            $table->foreignUuid('agency_id')->primary()->constrained('agencies')->restrictOnDelete();
            $table->string('whatsapp_phone', 16)->nullable();
            $table->string('instagram_username', 30)->nullable();
            $table->string('client_brand_color', 7)->nullable();
            $table->string('short_description', 160)->nullable();
            $table->text('about_us')->nullable();
            $table->string('cover_path')->nullable();
            $table->boolean('show_deliverable_deadlines')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('agency_watermark_settings', function (Blueprint $table) {
            $table->foreignUuid('agency_id')->primary()->constrained('agencies')->restrictOnDelete();
            $table->enum('mode', ['text', 'logo']);
            $table->string('text', 160)->nullable();
            $table->enum('position', ['top-left', 'top-right', 'center', 'bottom-left', 'bottom-right', 'repeated-diagonal']);
            $table->unsignedSmallInteger('size_percent');
            $table->unsignedSmallInteger('opacity_percent');
            $table->enum('color', ['white', 'dark']);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('user_notification_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            foreach (['enquiries', 'messages', 'tasks', 'shoot_reminders', 'meeting_reminders', 'deliverables', 'payments_due', 'leave_expenses', 'partners', 'subscription_expiry'] as $topic) {
                $table->boolean($topic)->nullable();
            }
            $table->boolean('quiet_hours_enabled')->nullable();
            $table->time('quiet_start')->nullable();
            $table->time('quiet_end')->nullable();
            $table->string('timezone', 100)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('agency_master_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->enum('category', ['lead_sources', 'teams', 'crew_roles', 'deliverable_types', 'leave_types']);
            $table->string('name', 100);
            $table->string('normalized_name', 100);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['agency_id', 'id'], 'master_items_scoped_id_unique');
            $table->unique(['agency_id', 'category', 'normalized_name'], 'master_items_scoped_name_unique');
            $table->index(['agency_id', 'category', 'archived_at', 'sort_order', 'id'], 'master_items_listing_index');
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['agency_settings', 'agency_watermark_settings', 'user_notification_preferences', 'agency_master_items'] as $table) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_revision_check CHECK (revision >= 1)");
            }
            DB::statement('ALTER TABLE agency_watermark_settings ADD CONSTRAINT watermark_percent_check CHECK (size_percent BETWEEN 1 AND 100 AND opacity_percent BETWEEN 1 AND 100)');
            DB::statement('ALTER TABLE agency_master_items ADD CONSTRAINT master_items_order_check CHECK (sort_order >= 0)');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Settings rollback requires reviewed recovery; preserve configuration and historical list references.');
    }
};
