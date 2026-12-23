<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_dashboard_preferences')) {
            Schema::create('user_dashboard_preferences', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('default_date_range', 32)->default('today');
                $table->boolean('remember_last_date_range')->default(false);
                $table->string('last_date_preset', 32)->nullable();
                $table->date('last_start_date')->nullable();
                $table->date('last_end_date')->nullable();
                $table->string('default_warehouse_mode', 16)->default('all');
                $table->unsignedBigInteger('default_warehouse_id')->nullable();
                $table->boolean('remember_last_warehouse')->default(false);
                $table->unsignedSmallInteger('auto_refresh_interval')->default(0);
                $table->boolean('compare_previous_period')->default(false);
                $table->string('layout_density', 16)->default('comfortable');
                $table->json('visible_widgets')->nullable();
                $table->json('store_warehouse_preferences')->nullable();
                $table->timestamps();

                $table->foreign('user_id', 'udp_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_dashboard_preferences');
    }
};
