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
        if (! Schema::hasTable('store_pos_category_orders')) {
            Schema::create('store_pos_category_orders', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('category_id');
                $table->unsignedInteger('sort_order');
                $table->timestamps();

                $table->unique(['store_id', 'category_id'], 'uniq_spco_store_category');
                $table->index(['tenant_id', 'store_id', 'sort_order'], 'idx_spco_tenant_store_sort');

                if (Schema::hasTable('tenants')) {
                    $table->foreign('tenant_id', 'fk_spco_tenant')
                        ->references('id')->on('tenants')
                        ->onUpdate('cascade')
                        ->onDelete('cascade');
                }
                if (Schema::hasTable('stores')) {
                    $table->foreign('store_id', 'fk_spco_store')
                        ->references('id')->on('stores')
                        ->onDelete('cascade');
                }
                if (Schema::hasTable('product_categories')) {
                    $table->foreign('category_id', 'fk_spco_category')
                        ->references('id')->on('product_categories')
                        ->onDelete('cascade');
                }
            });
        }

        if (! Schema::hasTable('store_pos_product_orders')) {
            Schema::create('store_pos_product_orders', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id');
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('category_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedInteger('sort_order');
                $table->timestamps();

                $table->unique(['store_id', 'category_id', 'product_id'], 'uniq_sppo_store_cat_prod');
                $table->index(['tenant_id', 'store_id', 'category_id', 'sort_order'], 'idx_sppo_tenant_store_cat_sort');
                $table->index(['product_id', 'category_id'], 'idx_sppo_product_cat');

                if (Schema::hasTable('tenants')) {
                    $table->foreign('tenant_id', 'fk_sppo_tenant')
                        ->references('id')->on('tenants')
                        ->onUpdate('cascade')
                        ->onDelete('cascade');
                }
                if (Schema::hasTable('stores')) {
                    $table->foreign('store_id', 'fk_sppo_store')
                        ->references('id')->on('stores')
                        ->onDelete('cascade');
                }
                if (Schema::hasTable('product_categories')) {
                    $table->foreign('category_id', 'fk_sppo_category')
                        ->references('id')->on('product_categories')
                        ->onDelete('cascade');
                }
                if (Schema::hasTable('products')) {
                    $table->foreign('product_id', 'fk_sppo_product')
                        ->references('id')->on('products')
                        ->onDelete('cascade');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_pos_product_orders');
        Schema::dropIfExists('store_pos_category_orders');
    }
};
