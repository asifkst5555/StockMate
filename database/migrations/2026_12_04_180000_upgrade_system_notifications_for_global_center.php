<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('system_notifications')) {
            return;
        }

        Schema::table('system_notifications', function (Blueprint $table) {
            if (!Schema::hasColumn('system_notifications', 'tenant_id')) {
                $table->string('tenant_id', 64)->nullable()->after('id')->index();
            }
            if (!Schema::hasColumn('system_notifications', 'store_id')) {
                $table->unsignedBigInteger('store_id')->nullable()->after('tenant_id')->index();
            }
            if (!Schema::hasColumn('system_notifications', 'category')) {
                $table->string('category', 32)->default('system')->after('type')->index();
            }
            if (!Schema::hasColumn('system_notifications', 'event_type')) {
                $table->string('event_type', 64)->nullable()->after('category')->index();
            }
            if (!Schema::hasColumn('system_notifications', 'priority')) {
                $table->string('priority', 16)->default('normal')->after('event_type')->index();
            }
            if (!Schema::hasColumn('system_notifications', 'entity_type')) {
                $table->string('entity_type', 64)->nullable()->after('action_url');
            }
            if (!Schema::hasColumn('system_notifications', 'entity_id')) {
                $table->unsignedBigInteger('entity_id')->nullable()->after('entity_type');
            }
            if (!Schema::hasColumn('system_notifications', 'dedupe_key')) {
                $table->string('dedupe_key', 128)->nullable()->after('entity_id')->index();
            }

            $table->index(['tenant_id', 'user_id', 'is_read', 'created_at'], 'idx_sys_notif_tenant_user_read_created');
            $table->index(['user_id', 'category', 'created_at'], 'idx_sys_notif_user_cat_created');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('system_notifications')) {
            return;
        }

        Schema::table('system_notifications', function (Blueprint $table) {
            $table->dropIndex('idx_sys_notif_tenant_user_read_created');
            $table->dropIndex('idx_sys_notif_user_cat_created');
            foreach (['tenant_id', 'store_id', 'category', 'event_type', 'priority', 'entity_type', 'entity_id', 'dedupe_key'] as $col) {
                if (Schema::hasColumn('system_notifications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
