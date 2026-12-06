<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Creates foundation for user-specific private offers and targeted assignments.
     */
    public function up(): void
    {
        Schema::create('private_plan_offers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id')->index();
            $table->string('name', 255);
            $table->string('offer_code', 64)->nullable()->index();
            $table->double('custom_price')->nullable()->comment('Fixed custom price override');
            $table->double('discount_percentage')->nullable()->comment('Percentage discount off base plan price');
            $table->unsignedInteger('custom_duration_days')->nullable()->comment('Optional custom subscription duration in days');
            $table->unsignedInteger('trial_days')->nullable()->comment('Optional granted trial days');
            $table->unsignedInteger('max_redemptions')->nullable()->comment('Max redemptions overall; null = unlimited');
            $table->unsignedInteger('redemptions_count')->default(0);
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('plan_id')
                ->references('id')
                ->on('plans')
                ->onDelete('cascade');

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::create('private_plan_targets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offer_id');
            $table->unsignedBigInteger('user_id')->comment('Store Admin / Account Owner user ID');
            $table->string('tenant_id', 255)->nullable()->index()->comment('Primary store tenant reference');
            $table->timestamp('redeemed_at')->nullable();
            $table->string('status', 32)->default('available')->index()->comment('available, redeemed, revoked, expired');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['offer_id', 'user_id'], 'private_offer_user_unique');

            $table->foreign('offer_id')
                ->references('id')
                ->on('private_plan_offers')
                ->onDelete('cascade');

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('private_plan_targets');
        Schema::dropIfExists('private_plan_offers');
    }
};
