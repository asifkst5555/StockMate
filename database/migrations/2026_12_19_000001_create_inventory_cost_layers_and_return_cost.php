<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_cost_layers')) {
            Schema::create('inventory_cost_layers', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable()->index();
                $table->unsignedBigInteger('warehouse_id')->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('source_type', 191)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->unsignedBigInteger('source_item_id')->nullable();
                $table->double('unit_cost', 15, 6);
                $table->double('quantity_initial', 15, 6);
                $table->double('quantity_remaining', 15, 6);
                $table->timestamp('received_at')->nullable();
                $table->timestamps();

                $table->index(['warehouse_id', 'product_id', 'quantity_remaining', 'id'], 'icl_fifo_lookup_idx');
                $table->index(['source_type', 'source_id'], 'icl_source_lookup_idx');
            });
        }

        if (Schema::hasTable('sale_return_items') && ! Schema::hasColumn('sale_return_items', 'product_cost')) {
            Schema::table('sale_return_items', function (Blueprint $table) {
                $table->double('product_cost', 15, 6)->nullable()->after('product_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sale_return_items') && Schema::hasColumn('sale_return_items', 'product_cost')) {
            Schema::table('sale_return_items', function (Blueprint $table) {
                $table->dropColumn('product_cost');
            });
        }

        Schema::dropIfExists('inventory_cost_layers');
    }
};
