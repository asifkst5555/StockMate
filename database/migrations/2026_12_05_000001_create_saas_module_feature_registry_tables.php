<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saas_modules')) {
            Schema::create('saas_modules', function (Blueprint $table) {
                $table->id();
                $table->string('key', 64)->unique();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->string('category', 64)->default('core')->index();
                $table->string('name', 120);
                $table->text('description')->nullable();
                $table->string('icon', 64)->nullable();
                $table->boolean('is_core')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->foreign('parent_id')
                    ->references('id')
                    ->on('saas_modules')
                    ->onDelete('set null');
            });
        }

        if (! Schema::hasTable('saas_features')) {
            Schema::create('saas_features', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('module_id')->index();
                $table->string('key', 80)->unique();
                $table->string('name', 120);
                $table->text('description')->nullable();
                $table->string('feature_type', 24)->default('boolean');
                $table->string('legacy_plan_feature_column', 80)->nullable()->index();
                $table->json('permission_keys')->nullable();
                $table->boolean('default_enabled')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->foreign('module_id')
                    ->references('id')
                    ->on('saas_modules')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('saas_feature_dependencies')) {
            Schema::create('saas_feature_dependencies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('feature_id');
                $table->unsignedBigInteger('depends_on_feature_id');
                $table->timestamps();

                $table->unique(['feature_id', 'depends_on_feature_id'], 'saas_feat_dep_unique');
                $table->foreign('feature_id')
                    ->references('id')
                    ->on('saas_features')
                    ->onDelete('cascade');
                $table->foreign('depends_on_feature_id')
                    ->references('id')
                    ->on('saas_features')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('plan_entitlements')) {
            Schema::create('plan_entitlements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('plan_id')->index();
                $table->unsignedBigInteger('module_id')->index();
                $table->unsignedBigInteger('feature_id')->nullable()->index();
                $table->string('entitlement_key', 100);
                $table->boolean('is_enabled')->default(false);
                $table->integer('limit_value')->nullable();
                $table->json('config_json')->nullable();
                $table->timestamps();

                $table->unique(['plan_id', 'entitlement_key'], 'plan_entitlements_plan_key_unique');
                $table->foreign('plan_id')
                    ->references('id')
                    ->on('plans')
                    ->onDelete('cascade');
                $table->foreign('module_id')
                    ->references('id')
                    ->on('saas_modules')
                    ->onDelete('cascade');
                $table->foreign('feature_id')
                    ->references('id')
                    ->on('saas_features')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('tenant_entitlement_overrides')) {
            Schema::create('tenant_entitlement_overrides', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('owner_user_id')->index();
                $table->string('tenant_id')->nullable()->index();
                $table->unsignedBigInteger('module_id')->nullable()->index();
                $table->unsignedBigInteger('feature_id')->nullable()->index();
                $table->string('scope_key', 140);
                $table->string('override_mode', 24)->default('enable');
                $table->integer('limit_value')->nullable();
                $table->string('reason', 255);
                $table->timestamp('expires_at')->nullable()->index();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['owner_user_id', 'scope_key'], 'tenant_overrides_owner_scope_unique');
                $table->foreign('owner_user_id')
                    ->references('id')
                    ->on('users')
                    ->onDelete('cascade');
                $table->foreign('tenant_id')
                    ->references('id')
                    ->on('tenants')
                    ->onDelete('cascade');
                $table->foreign('module_id')
                    ->references('id')
                    ->on('saas_modules')
                    ->onDelete('cascade');
                $table->foreign('feature_id')
                    ->references('id')
                    ->on('saas_features')
                    ->onDelete('cascade');
                $table->foreign('created_by')
                    ->references('id')
                    ->on('users')
                    ->onDelete('set null');
            });
        }

        if (! Schema::hasTable('saas_entitlement_audit_logs')) {
            Schema::create('saas_entitlement_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('actor_id')->nullable()->index();
                $table->string('action', 80)->index();
                $table->string('target_type', 80)->index();
                $table->string('target_id', 80)->nullable();
                $table->json('previous_state')->nullable();
                $table->json('new_state')->nullable();
                $table->string('reason', 255)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                $table->foreign('actor_id')
                    ->references('id')
                    ->on('users')
                    ->onDelete('set null');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_entitlement_audit_logs');
        Schema::dropIfExists('tenant_entitlement_overrides');
        Schema::dropIfExists('plan_entitlements');
        Schema::dropIfExists('saas_feature_dependencies');
        Schema::dropIfExists('saas_features');
        Schema::dropIfExists('saas_modules');
    }
};
