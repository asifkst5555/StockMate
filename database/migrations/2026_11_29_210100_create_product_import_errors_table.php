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
        Schema::create('product_import_errors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_import_id')->index();
            $table->string('tenant_id')->index();
            $table->integer('row_number');
            $table->string('sku')->nullable()->index();
            $table->string('product_name')->nullable();
            $table->json('errors');
            $table->json('raw_data')->nullable();
            $table->timestamps();

            $table->foreign('product_import_id')
                ->references('id')
                ->on('product_imports')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_import_errors');
    }
};
