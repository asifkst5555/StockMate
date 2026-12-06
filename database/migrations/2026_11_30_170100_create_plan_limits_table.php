<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Defines structured quantitative plan limits.
     * Value of -1 denotes unlimited.
     */
    public function up(): void
    {
        Schema::create('plan_limits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id')->unique();
            $table->integer('max_stores')->nullable()->default(null)->comment('Null falls back to plans.no_of_stores');
            $table->integer('max_products')->default(-1)->comment('-1 = unlimited');
            $table->integer('max_monthly_sales')->default(-1)->comment('-1 = unlimited');
            $table->integer('max_users')->default(-1)->comment('Sub-users (cashiers/managers); -1 = unlimited');
            $table->integer('max_warehouses')->default(-1)->comment('-1 = unlimited');
            $table->timestamps();

            $table->foreign('plan_id')
                ->references('id')
                ->on('plans')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_limits');
    }
};
