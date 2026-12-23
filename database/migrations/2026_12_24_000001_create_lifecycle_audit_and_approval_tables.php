<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lifecycle_audit_logs')) {
            Schema::create('lifecycle_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable()->index();
                $table->unsignedBigInteger('store_id')->nullable()->index();
                $table->unsignedBigInteger('actor_user_id')->nullable()->index();
                $table->string('actor_name', 191)->nullable();
                $table->string('actor_role', 100)->nullable();
                $table->string('entity_type', 64)->index();
                $table->string('entity_id', 64)->index();
                $table->string('entity_reference', 191)->nullable();
                $table->string('action', 40)->index();
                $table->string('reason', 500)->nullable();
                $table->json('before_values')->nullable();
                $table->json('after_values')->nullable();
                $table->json('related_transaction_ids')->nullable();
                $table->unsignedBigInteger('approval_request_id')->nullable()->index();
                $table->unsignedBigInteger('approved_by_user_id')->nullable();
                $table->string('approved_by_role', 100)->nullable();
                $table->string('correlation_id', 64)->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 500)->nullable();
                $table->timestamp('created_at')->nullable()->index();

                $table->index(['tenant_id', 'entity_type', 'entity_id'], 'lal_tenant_entity_idx');
                $table->index(['tenant_id', 'action', 'created_at'], 'lal_tenant_action_created_idx');
            });
        }

        if (! Schema::hasTable('lifecycle_approval_requests')) {
            Schema::create('lifecycle_approval_requests', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable()->index();
                $table->unsignedBigInteger('store_id')->nullable()->index();
                $table->string('entity_type', 64)->index();
                $table->unsignedBigInteger('entity_id')->index();
                $table->string('entity_reference', 191)->nullable();
                $table->string('action', 32)->index();
                $table->json('payload_json')->nullable();
                $table->string('reason', 500);
                $table->string('target_state_hash', 64)->nullable();
                $table->string('status', 24)->default('pending')->index();
                $table->unsignedBigInteger('requested_by')->index();
                $table->string('requested_role', 100)->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable()->index();
                $table->string('reviewed_role', 100)->nullable();
                $table->string('review_note', 500)->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();

                $table->index(['tenant_id', 'status', 'entity_type'], 'lar_tenant_status_entity_idx');
                $table->index(['tenant_id', 'entity_type', 'entity_id', 'status'], 'lar_tenant_target_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lifecycle_approval_requests');
        Schema::dropIfExists('lifecycle_audit_logs');
    }
};
