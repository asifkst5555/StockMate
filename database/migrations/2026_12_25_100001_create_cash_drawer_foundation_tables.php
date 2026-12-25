<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase A: Create normalized Cash Drawer, Shift Ledger, Terminal, Device, and Denomination foundations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('currency_denominations')) {
            Schema::create('currency_denominations', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->unsignedBigInteger('currency_id');
                $table->decimal('value', 15, 2);
                $table->unsignedBigInteger('value_minor');
                $table->string('label', 32);
                $table->string('type', 16)->default('note'); // note | coin
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['currency_id', 'is_active', 'sort_order'], 'cd_currency_active_sort_idx');
                $table->unique(['tenant_id', 'currency_id', 'value_minor'], 'cd_tenant_currency_minor_unique');

                $table->foreign('tenant_id')
                    ->references('id')->on('tenants')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->foreign('currency_id')
                    ->references('id')->on('currencies')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('pos_register_terminals')) {
            Schema::create('pos_register_terminals', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->string('name', 100);
                $table->string('code', 32);
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->unique(['tenant_id', 'code'], 'prt_tenant_code_unique');
                $table->index(['tenant_id', 'is_active'], 'prt_tenant_active_idx');

                $table->foreign('tenant_id')
                    ->references('id')->on('tenants')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->foreign('warehouse_id')
                    ->references('id')->on('warehouses')
                    ->onUpdate('cascade')
                    ->onDelete('set null');
            });
        }

        if (! Schema::hasTable('pos_register_shifts')) {
            Schema::create('pos_register_shifts', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('legacy_pos_register_id')->nullable();
                $table->unsignedBigInteger('terminal_id')->nullable();
                $table->unsignedBigInteger('opened_by_user_id');
                $table->unsignedBigInteger('assigned_cashier_id');
                $table->unsignedBigInteger('closed_by_user_id')->nullable();
                $table->unsignedBigInteger('approved_by_user_id')->nullable();
                $table->unsignedBigInteger('currency_id')->nullable();
                $table->string('status', 32)->default('open'); // open | closed_pending_review | reconciled | disputed
                // Lock tokens enforce single open shift per terminal and per cashier at DB level
                $table->string('active_terminal_lock', 128)->nullable()->unique('prs_active_terminal_lock_unique');
                $table->string('active_cashier_lock', 128)->nullable()->unique('prs_active_cashier_lock_unique');
                $table->decimal('opening_float', 15, 2)->default(0);
                $table->decimal('expected_cash_sales', 15, 2)->default(0);
                $table->decimal('expected_cash_refunds', 15, 2)->default(0);
                $table->decimal('expected_cash_in', 15, 2)->default(0);
                $table->decimal('expected_cash_out', 15, 2)->default(0);
                $table->decimal('expected_closing_cash', 15, 2)->default(0);
                $table->decimal('counted_closing_cash', 15, 2)->nullable();
                $table->decimal('cash_variance', 15, 2)->nullable();
                $table->boolean('is_blind_close')->default(false);
                $table->json('method_totals_snapshot')->nullable();
                $table->text('opening_notes')->nullable();
                $table->text('closing_notes')->nullable();
                $table->text('approval_notes')->nullable();
                $table->timestamp('opened_at')->useCurrent();
                $table->timestamp('closed_at')->nullable();
                $table->timestamp('reconciled_at')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status', 'opened_at'], 'prs_tenant_status_opened_idx');
                $table->index(['assigned_cashier_id', 'status'], 'prs_cashier_status_idx');

                $table->foreign('tenant_id')
                    ->references('id')->on('tenants')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->foreign('legacy_pos_register_id')
                    ->references('id')->on('pos_register')
                    ->onUpdate('cascade')
                    ->onDelete('set null');

                $table->foreign('terminal_id')
                    ->references('id')->on('pos_register_terminals')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');

                $table->foreign('opened_by_user_id')
                    ->references('id')->on('users')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');

                $table->foreign('assigned_cashier_id')
                    ->references('id')->on('users')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');

                $table->foreign('closed_by_user_id')
                    ->references('id')->on('users')
                    ->onUpdate('cascade')
                    ->onDelete('set null');

                $table->foreign('approved_by_user_id')
                    ->references('id')->on('users')
                    ->onUpdate('cascade')
                    ->onDelete('set null');

                $table->foreign('currency_id')
                    ->references('id')->on('currencies')
                    ->onUpdate('cascade')
                    ->onDelete('set null');
            });
        }

        if (! Schema::hasTable('cash_counts')) {
            Schema::create('cash_counts', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('shift_id')->nullable();
                $table->unsignedBigInteger('currency_id')->nullable();
                $table->string('context', 40); // opening_float | checkout_tendered | checkout_change | cash_in | cash_out | spot_check | closing_count | reconciliation_recount
                $table->string('reference_type', 40)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->bigInteger('total_minor')->default(0);
                $table->unsignedBigInteger('counted_by_user_id');
                $table->string('notes', 500)->nullable();
                $table->timestamp('counted_at')->useCurrent();
                $table->timestamps();

                $table->index(['shift_id', 'context'], 'cc_shift_context_idx');
                $table->index(['tenant_id', 'counted_at'], 'cc_tenant_counted_idx');

                $table->foreign('tenant_id')
                    ->references('id')->on('tenants')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->foreign('shift_id')
                    ->references('id')->on('pos_register_shifts')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');

                $table->foreign('currency_id')
                    ->references('id')->on('currencies')
                    ->onUpdate('cascade')
                    ->onDelete('set null');

                $table->foreign('counted_by_user_id')
                    ->references('id')->on('users')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('cash_count_items')) {
            Schema::create('cash_count_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('cash_count_id');
                $table->unsignedBigInteger('denomination_id')->nullable();
                $table->decimal('denomination_value', 15, 2);
                $table->unsignedBigInteger('value_minor');
                $table->string('denomination_type', 16)->default('note');
                $table->unsignedInteger('quantity');
                $table->decimal('subtotal', 15, 2);
                $table->unsignedBigInteger('subtotal_minor');
                $table->timestamps();

                $table->index(['cash_count_id'], 'cci_count_idx');

                $table->foreign('cash_count_id')
                    ->references('id')->on('cash_counts')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->foreign('denomination_id')
                    ->references('id')->on('currency_denominations')
                    ->onUpdate('cascade')
                    ->onDelete('set null');
            });
        }

        if (! Schema::hasTable('cash_drawer_movements')) {
            Schema::create('cash_drawer_movements', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('shift_id');
                $table->unsignedBigInteger('actor_user_id');
                $table->string('movement_type', 40); // opening_float | sale_cash | refund_cash | cash_in | cash_out | payment_reversal | reconciliation_adjustment
                $table->string('direction', 8); // in | out
                $table->decimal('amount', 15, 2);
                $table->unsignedBigInteger('amount_minor');
                $table->decimal('tendered_amount', 15, 2)->nullable();
                $table->decimal('change_amount', 15, 2)->nullable();
                $table->string('reference_type', 40)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('reason_code', 50)->nullable();
                $table->string('reason', 500)->nullable();
                $table->string('idempotency_key', 128)->nullable();
                $table->unsignedBigInteger('cash_count_id')->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->unique(['tenant_id', 'actor_user_id', 'idempotency_key'], 'cdm_tenant_actor_idem_unique');
                $table->index(['shift_id', 'movement_type', 'occurred_at'], 'cdm_shift_type_occurred_idx');
                $table->index(['reference_type', 'reference_id'], 'cdm_ref_idx');

                $table->foreign('tenant_id')
                    ->references('id')->on('tenants')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->foreign('shift_id')
                    ->references('id')->on('pos_register_shifts')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');

                $table->foreign('actor_user_id')
                    ->references('id')->on('users')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');

                $table->foreign('cash_count_id')
                    ->references('id')->on('cash_counts')
                    ->onUpdate('cascade')
                    ->onDelete('set null');
            });
        }

        if (! Schema::hasTable('cash_drawer_devices')) {
            Schema::create('cash_drawer_devices', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('terminal_id');
                $table->string('name', 100);
                $table->string('drawer_mode', 24)->default('hybrid'); // manual | physical | hybrid
                $table->string('connection_type', 24)->default('none'); // none | receipt_printer | usb | lan
                $table->string('transport', 24)->default('none'); // none | local_bridge | network_tcp | web_serial | web_usb
                $table->string('host', 191)->nullable();
                $table->unsignedSmallInteger('port')->nullable();
                $table->string('printer_identifier', 191)->nullable();
                $table->string('paper_width', 16)->default('80mm');
                $table->unsignedTinyInteger('drawer_kick_pin')->default(2);
                $table->unsignedSmallInteger('pulse_on_ms')->default(100);
                $table->unsignedSmallInteger('pulse_off_ms')->default(500);
                $table->string('escpos_hex_override', 64)->nullable();
                $table->boolean('auto_open_on_cash_sale')->default(false);
                $table->boolean('auto_open_on_refund')->default(false);
                $table->boolean('auto_open_on_cash_in_out')->default(false);
                $table->string('last_health_status', 32)->nullable();
                $table->timestamp('last_health_checked_at')->nullable();
                $table->string('last_error', 500)->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'terminal_id'], 'cdd_tenant_terminal_unique');

                $table->foreign('tenant_id')
                    ->references('id')->on('tenants')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->foreign('terminal_id')
                    ->references('id')->on('pos_register_terminals')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('cash_drawer_events')) {
            Schema::create('cash_drawer_events', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('shift_id')->nullable();
                $table->unsignedBigInteger('terminal_id')->nullable();
                $table->unsignedBigInteger('device_id')->nullable();
                $table->unsignedBigInteger('actor_user_id');
                $table->string('trigger_type', 32); // sale_checkout | refund | cash_in | cash_out | shift_open | shift_close | manual_open | device_test
                $table->string('execution_mode', 24); // hardware_escpos | manual
                $table->string('status', 32); // hardware_confirmed | hardware_failed | manual_recorded | logged
                $table->string('reference_type', 40)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('reason', 500)->nullable();
                $table->string('error_message', 500)->nullable();
                $table->string('idempotency_key', 128)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['tenant_id', 'occurred_at'], 'cde_tenant_occurred_idx');
                $table->index(['shift_id', 'execution_mode', 'status'], 'cde_shift_mode_status_idx');

                $table->foreign('tenant_id')
                    ->references('id')->on('tenants')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->foreign('shift_id')
                    ->references('id')->on('pos_register_shifts')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');

                $table->foreign('terminal_id')
                    ->references('id')->on('pos_register_terminals')
                    ->onUpdate('cascade')
                    ->onDelete('set null');

                $table->foreign('device_id')
                    ->references('id')->on('cash_drawer_devices')
                    ->onUpdate('cascade')
                    ->onDelete('set null');

                $table->foreign('actor_user_id')
                    ->references('id')->on('users')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_drawer_events');
        Schema::dropIfExists('cash_drawer_devices');
        Schema::dropIfExists('cash_drawer_movements');
        Schema::dropIfExists('cash_count_items');
        Schema::dropIfExists('cash_counts');
        Schema::dropIfExists('pos_register_shifts');
        Schema::dropIfExists('pos_register_terminals');
        Schema::dropIfExists('currency_denominations');
    }
};
