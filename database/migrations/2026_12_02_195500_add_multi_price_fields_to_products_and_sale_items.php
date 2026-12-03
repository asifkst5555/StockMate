<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'showroom_price')) {
                    $table->double('showroom_price')->nullable()->after('product_price');
                }
                if (! Schema::hasColumn('products', 'wholesale_price')) {
                    $table->double('wholesale_price')->nullable()->after('showroom_price');
                }
            });
        }

        if (Schema::hasTable('sale_items')) {
            Schema::table('sale_items', function (Blueprint $table) {
                if (! Schema::hasColumn('sale_items', 'price_type')) {
                    $table->string('price_type', 20)->nullable()->after('product_id');
                }
                if (! Schema::hasColumn('sale_items', 'product_cost')) {
                    $table->double('product_cost')->nullable()->after('product_price');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('products')) {
            $dropColumns = [];
            if (Schema::hasColumn('products', 'showroom_price')) {
                $dropColumns[] = 'showroom_price';
            }
            if (Schema::hasColumn('products', 'wholesale_price')) {
                $dropColumns[] = 'wholesale_price';
            }
            if (! empty($dropColumns)) {
                Schema::table('products', function (Blueprint $table) use ($dropColumns) {
                    $table->dropColumn($dropColumns);
                });
            }
        }

        if (Schema::hasTable('sale_items')) {
            $dropColumns = [];
            if (Schema::hasColumn('sale_items', 'price_type')) {
                $dropColumns[] = 'price_type';
            }
            if (Schema::hasColumn('sale_items', 'product_cost')) {
                $dropColumns[] = 'product_cost';
            }
            if (! empty($dropColumns)) {
                Schema::table('sale_items', function (Blueprint $table) use ($dropColumns) {
                    $table->dropColumn($dropColumns);
                });
            }
        }
    }
};
