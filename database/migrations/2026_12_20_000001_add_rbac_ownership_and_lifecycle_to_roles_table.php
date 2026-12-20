<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        Schema::table('roles', function (Blueprint $table) {
            if (! Schema::hasColumn('roles', 'owner_user_id')) {
                $table->unsignedBigInteger('owner_user_id')->nullable()->after('tenant_id');
                $table->foreign('owner_user_id', 'roles_owner_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->onUpdate('restrict')
                    ->onDelete('restrict');
            }

            if (! Schema::hasColumn('roles', 'store_id')) {
                $table->unsignedBigInteger('store_id')->nullable()->after('owner_user_id');
                $table->foreign('store_id', 'roles_store_id_foreign')
                    ->references('id')
                    ->on('stores')
                    ->onUpdate('restrict')
                    ->onDelete('restrict');
            }

            if (! Schema::hasColumn('roles', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('guard_name');
            }

            if (! Schema::hasColumn('roles', 'is_system')) {
                $table->boolean('is_system')->default(false)->after('is_active');
            }

            if (! Schema::hasColumn('roles', 'is_system_preset')) {
                $table->boolean('is_system_preset')->default(false)->after('is_system');
            }

            if (! Schema::hasColumn('roles', 'template_key')) {
                $table->string('template_key', 50)->nullable()->after('display_name');
            }

            if (! Schema::hasColumn('roles', 'is_customized')) {
                $table->boolean('is_customized')->default(false)->after('template_key');
            }

            if (! Schema::hasColumn('roles', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('is_customized');
            }

            if (! Schema::hasColumn('roles', 'deactivated_at')) {
                $table->timestamp('deactivated_at')->nullable()->after('archived_at');
            }

            if (! Schema::hasColumn('roles', 'deactivated_by')) {
                $table->unsignedBigInteger('deactivated_by')->nullable()->after('deactivated_at');
                $table->foreign('deactivated_by', 'roles_deactivated_by_foreign')
                    ->references('id')
                    ->on('users')
                    ->onUpdate('cascade')
                    ->onDelete('set null');
            }
        });

        // Mark only built-in root system identities; do NOT backfill custom tenant roles in P0.
        DB::table('roles')
            ->whereIn('name', ['superadmin', 'admin'])
            ->whereNull('tenant_id')
            ->update([
                'is_system' => true,
                'is_active' => true,
            ]);

        // Composite lookup index for multi-store resolution
        try {
            Schema::table('roles', function (Blueprint $table) {
                $table->index(['owner_user_id', 'store_id', 'is_active', 'archived_at'], 'roles_owner_store_active_idx');
            });
        } catch (\Throwable $e) {
            // Index already exists
        }

        // MySQL virtual generated column + secondary unique index enforces DB-level uniqueness when
        // owner_user_id IS NOT NULL and store_id IS NULL, while keeping un-backfilled historical rows
        // (owner_user_id IS NULL) non-colliding across tenants.
        if (DB::getDriverName() === 'mysql' && ! Schema::hasColumn('roles', 'store_scope_id')) {
            DB::statement('ALTER TABLE `roles` ADD COLUMN `store_scope_id` BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(`store_id`, 0)) VIRTUAL AFTER `store_id`');
            DB::statement('ALTER TABLE `roles` ADD UNIQUE INDEX `roles_owner_store_scope_name_guard_unique` (`owner_user_id`, `store_scope_id`, `name`, `guard_name`)');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('roles', 'store_scope_id')) {
            try {
                DB::statement('ALTER TABLE `roles` DROP INDEX `roles_owner_store_scope_name_guard_unique`');
            } catch (\Throwable $e) {
            }
            try {
                DB::statement('ALTER TABLE `roles` DROP COLUMN `store_scope_id`');
            } catch (\Throwable $e) {
            }
        }

        foreach (['roles_deactivated_by_foreign', 'roles_store_id_foreign', 'roles_owner_user_id_foreign'] as $fk) {
            try {
                Schema::table('roles', function (Blueprint $table) use ($fk) {
                    $table->dropForeign($fk);
                });
            } catch (\Throwable $e) {
            }
        }

        try {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropIndex('roles_owner_store_active_idx');
            });
        } catch (\Throwable $e) {
        }

        Schema::table('roles', function (Blueprint $table) {
            $dropCols = array_values(array_filter([
                'deactivated_by',
                'deactivated_at',
                'archived_at',
                'is_customized',
                'template_key',
                'is_system_preset',
                'is_system',
                'is_active',
                'store_id',
                'owner_user_id',
            ], fn (string $col) => Schema::hasColumn('roles', $col)));

            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
