<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add payload_hash and tenant/actor/idempotency_key uniqueness for cash_drawer_events
     * and payload_hash for cash_drawer_movements without altering existing records.
     */
    public function up(): void
    {
        if (Schema::hasTable('cash_drawer_events')) {
            Schema::table('cash_drawer_events', function (Blueprint $table) {
                if (! Schema::hasColumn('cash_drawer_events', 'payload_hash')) {
                    $table->string('payload_hash', 64)->nullable()->after('idempotency_key');
                }
                $table->unique(['tenant_id', 'actor_user_id', 'idempotency_key'], 'cde_tenant_actor_idem_unique');
            });
        }

        if (Schema::hasTable('cash_drawer_movements')) {
            Schema::table('cash_drawer_movements', function (Blueprint $table) {
                if (! Schema::hasColumn('cash_drawer_movements', 'payload_hash')) {
                    $table->string('payload_hash', 64)->nullable()->after('idempotency_key');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cash_drawer_events')) {
            Schema::table('cash_drawer_events', function (Blueprint $table) {
                $table->dropUnique('cde_tenant_actor_idem_unique');
            });

            if (Schema::hasColumn('cash_drawer_events', 'payload_hash')) {
                Schema::table('cash_drawer_events', function (Blueprint $table) {
                    $table->dropColumn('payload_hash');
                });
            }
        }

        if (Schema::hasTable('cash_drawer_movements')) {
            if (Schema::hasColumn('cash_drawer_movements', 'payload_hash')) {
                Schema::table('cash_drawer_movements', function (Blueprint $table) {
                    $table->dropColumn('payload_hash');
                });
            }
        }
    }
};
