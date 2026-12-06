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
        Schema::create('store_form_field_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('tenant_id')->nullable();
            $table->string('form_key', 100);
            $table->string('field_key', 100);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_required')->default(false);
            $table->string('custom_label')->nullable();
            $table->string('help_text')->nullable();
            $table->string('default_value')->nullable();
            $table->timestamps();

            $table->foreign('store_id')
                ->references('id')
                ->on('stores')
                ->onDelete('cascade');

            $table->unique(['store_id', 'form_key', 'field_key'], 'store_form_field_unique');
            $table->index(['tenant_id', 'form_key'], 'tenant_form_key_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_form_field_settings');
    }
};
