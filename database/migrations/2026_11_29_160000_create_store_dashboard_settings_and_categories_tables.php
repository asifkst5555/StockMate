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
        if (!Schema::hasTable('store_dashboard_settings')) {
            Schema::create('store_dashboard_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('store_id')->unique();
                $table->string('tenant_id')->index();
                $table->string('banner_title')->nullable();
                $table->text('banner_description')->nullable();
                $table->string('banner_eyebrow')->nullable();
                $table->boolean('show_browse_catalog_btn')->default(true);
                $table->string('browse_catalog_btn_text')->default('Browse Catalog');
                $table->string('browse_catalog_btn_url')->default('/app/user/products');
                $table->boolean('show_open_pos_btn')->default(true);
                $table->string('open_pos_btn_text')->default('Open POS');
                $table->string('open_pos_btn_url')->default('/app/user/pos');
                $table->timestamps();

                $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('store_dashboard_categories')) {
            Schema::create('store_dashboard_categories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('store_id')->index();
                $table->string('tenant_id')->index();
                $table->unsignedBigInteger('product_category_id');
                $table->string('display_title');
                $table->text('description')->nullable();
                $table->string('icon')->nullable()->default('leaf');
                $table->unsignedTinyInteger('sort_order')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
                $table->foreign('product_category_id')->references('id')->on('product_categories')->onDelete('cascade');
                $table->unique(['store_id', 'product_category_id'], 'uniq_store_prod_cat');
                $table->index(['store_id', 'is_active', 'sort_order'], 'idx_store_active_sort');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_dashboard_categories');
        Schema::dropIfExists('store_dashboard_settings');
    }
};
