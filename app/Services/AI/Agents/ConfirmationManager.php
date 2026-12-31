<?php

namespace App\Services\AI\Agents;

use App\Models\AI\AiActionProposal;
use App\Models\User;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\Security\AiPermissionRegistry;
use App\Services\AI\Security\AiUserAccessService;
use App\Services\PlanFeatureService;
use App\Services\Subscription\SubscriptionQuotaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ConfirmationManager
{
    public function __construct(private readonly PlanFeatureService $planFeatureService)
    {
    }

    /**
     * Confirm and execute a pending draft proposal inside a locked transaction.
     * Re-validates ownership, tenant isolation, expiry, subscription entitlement, and RBAC permissions.
     *
     * @return array<string, mixed>
     */
    public function confirm(string $proposalUuid, User $actor): array
    {
        $context = AICopilotContext::fromAuthenticatedUser($actor);

        if (! $context->isSuperAdmin && ! $this->planFeatureService->hasFeature($actor, 'ai_actions')) {
            throw new AccessDeniedHttpException('Your current subscription plan does not allow AI action execution.');
        }

        return DB::transaction(function () use ($proposalUuid, $actor, $context): array {
            $proposal = AiActionProposal::where('uuid', $proposalUuid)->lockForUpdate()->first();

            if (! $proposal) {
                throw new NotFoundHttpException('AI action proposal not found.');
            }

            if ($proposal->tenant_id !== $context->tenantId || (int) $proposal->user_id !== (int) $actor->id) {
                throw new AccessDeniedHttpException('You are not authorized to confirm this action proposal.');
            }

            if ($proposal->status !== AiActionProposal::STATUS_PENDING) {
                throw new ConflictHttpException("Proposal is already {$proposal->status} and cannot be executed again.");
            }

            if ($proposal->expires_at && $proposal->expires_at->isPast()) {
                $proposal->status = AiActionProposal::STATUS_EXPIRED;
                $proposal->save();
                throw new UnprocessableEntityHttpException('Action proposal has expired. Please request a fresh draft.');
            }

            $this->assertActionPermission($proposal->action_type, $actor, $context);

            if ($proposal->action_type === 'create_product_draft') {
                app(SubscriptionQuotaService::class)->assertCanCreate(
                    $actor,
                    SubscriptionQuotaService::RESOURCE_PRODUCTS
                );
            }

            $result = match ($proposal->action_type) {
                'create_product_draft' => $this->executeProductDraft($proposal, $context),
                'create_purchase_draft' => $this->executePurchaseDraft($proposal, $context),
                default => throw new UnprocessableEntityHttpException('Unsupported AI action proposal type.'),
            };

            $proposal->status = AiActionProposal::STATUS_EXECUTED;
            $proposal->confirmed_at = now();
            $proposal->confirmed_by = $actor->id;
            $proposal->executed_at = now();
            $proposal->result_json = $result;
            $proposal->save();

            Log::info('ai.action.executed', [
                'proposal_uuid' => $proposal->uuid,
                'action_type' => $proposal->action_type,
                'tenant_id' => $context->tenantId,
                'user_id' => $actor->id,
                'result' => $result,
            ]);

            return [
                'proposal' => $proposal->fresh(),
                'result' => $result,
            ];
        });
    }

    public function cancel(string $proposalUuid, User $actor): AiActionProposal
    {
        $context = AICopilotContext::fromAuthenticatedUser($actor);

        return DB::transaction(function () use ($proposalUuid, $actor, $context): AiActionProposal {
            $proposal = AiActionProposal::where('uuid', $proposalUuid)->lockForUpdate()->first();

            if (! $proposal) {
                throw new NotFoundHttpException('AI action proposal not found.');
            }

            if ($proposal->tenant_id !== $context->tenantId || (int) $proposal->user_id !== (int) $actor->id) {
                throw new AccessDeniedHttpException('You are not authorized to cancel this action proposal.');
            }

            if ($proposal->status !== AiActionProposal::STATUS_PENDING) {
                throw new ConflictHttpException("Proposal is already {$proposal->status}.");
            }

            $proposal->status = AiActionProposal::STATUS_CANCELLED;
            $proposal->save();

            Log::info('ai.action.cancelled', [
                'proposal_uuid' => $proposal->uuid,
                'action_type' => $proposal->action_type,
                'tenant_id' => $context->tenantId,
                'user_id' => $actor->id,
            ]);

            return $proposal->fresh();
        });
    }

    private function assertActionPermission(string $actionType, User $actor, AICopilotContext $context): void
    {
        if ($context->isSuperAdmin) {
            return;
        }

        $toolName = match ($actionType) {
            'create_product_draft' => 'propose_product_draft',
            'create_purchase_draft' => 'propose_purchase_draft',
            default => '',
        };

        /** @var AiUserAccessService $userAccess */
        $userAccess = app(AiUserAccessService::class);
        $policyReason = null;
        if ($toolName !== '' && ! $userAccess->isToolAllowedByPolicy($actor, $toolName, $policyReason)) {
            Log::warning('ai.action.confirm_denied', [
                'action_type' => $actionType,
                'user_id' => $actor->id,
                'tenant_id' => $context->tenantId,
                'reason' => $policyReason,
            ]);
            throw new AccessDeniedHttpException($policyReason ?: ('Permission denied for action: ' . $actionType));
        }

        $sec = AiPermissionRegistry::resolveSecurityContext($actor);
        if (! $sec['has_role']) {
            throw new AccessDeniedHttpException('No active role assigned for action: ' . $actionType);
        }

        if ($sec['is_root_owner']) {
            return;
        }

        $required = match ($actionType) {
            'create_product_draft' => ['manage_products', 'create_products'],
            'create_purchase_draft' => ['manage_purchase', 'create_purchase'],
            default => [],
        };

        if (! empty($required) && empty(array_intersect($required, $sec['effective_permissions']))) {
            Log::warning('ai.action.confirm_denied', [
                'action_type' => $actionType,
                'user_id' => $actor->id,
                'tenant_id' => $context->tenantId,
                'reason' => 'missing_rbac_or_plan_permission',
            ]);
            throw new AccessDeniedHttpException('Permission denied for action: ' . $actionType);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function executeProductDraft(AiActionProposal $proposal, AICopilotContext $context): array
    {
        $payload = $proposal->payload_json;
        $code = (string) ($payload['code'] ?? ('DRF-' . strtoupper(Str::random(6))));
        $productId = null;

        if (Schema::hasTable('products')) {
            $record = [
                'tenant_id' => $context->tenantId,
                'name' => (string) ($payload['name'] ?? 'Draft Product'),
                'code' => $code,
                'product_price' => (float) ($payload['product_price'] ?? 0),
                'product_cost' => (float) ($payload['product_cost'] ?? 0),
                'stock_alert' => (string) ($payload['stock_alert'] ?? '5'),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (Schema::hasColumn('products', 'product_code')) {
                $record['product_code'] = $code;
            }
            if (Schema::hasColumn('products', 'barcode_symbol')) {
                $record['barcode_symbol'] = 1;
            }
            if (Schema::hasColumn('products', 'product_category_id')) {
                $record['product_category_id'] = $this->resolveOrCreateCategoryId(
                    $context->tenantId,
                    isset($payload['product_category_id']) ? (int) $payload['product_category_id'] : null
                );
            }
            if (Schema::hasColumn('products', 'brand_id')) {
                $brandId = $this->resolveOptionalBrandId(
                    $context->tenantId,
                    isset($payload['brand_id']) ? (int) $payload['brand_id'] : null
                );
                if ($brandId !== null) {
                    $record['brand_id'] = $brandId;
                }
            }
            if (Schema::hasColumn('products', 'product_unit')) {
                $unitId = $this->resolveOrCreateUnitId(
                    $context->tenantId,
                    isset($payload['unit_id']) ? (int) $payload['unit_id'] : null
                );
                $record['product_unit'] = (string) $unitId;
                if (Schema::hasColumn('products', 'sale_unit')) {
                    $record['sale_unit'] = (string) $unitId;
                }
                if (Schema::hasColumn('products', 'purchase_unit')) {
                    $record['purchase_unit'] = (string) $unitId;
                }
            }
            if (Schema::hasColumn('products', 'warehouse_id') && ($payload['warehouse_id'] ?? null)) {
                $requestedWh = (int) $payload['warehouse_id'];
                $ownedWh = DB::table('warehouses')->where('id', $requestedWh)->where('tenant_id', $context->tenantId)->value('id');
                if (! $ownedWh) {
                    throw new AccessDeniedHttpException('Requested warehouse does not belong to your store.');
                }
                $record['warehouse_id'] = (int) $ownedWh;
            } elseif (Schema::hasColumn('products', 'warehouse_id')) {
                $whId = DB::table('warehouses')->where('tenant_id', $context->tenantId)->value('id');
                if ($whId) {
                    $record['warehouse_id'] = (int) $whId;
                }
            }
            if (Schema::hasColumn('products', 'main_product_id') && Schema::hasTable('main_products')) {
                $mainRow = [
                    'tenant_id' => $context->tenantId,
                    'name' => $record['name'],
                    'code' => $code,
                    'product_unit' => $record['product_unit'] ?? null,
                    'product_type' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if (Schema::hasColumn('main_products', 'is_active')) {
                    $mainRow['is_active'] = 0;
                }
                $record['main_product_id'] = (int) DB::table('main_products')->insertGetId($mainRow);
            }
            if (Schema::hasColumn('products', 'is_active')) {
                $record['is_active'] = 0;
            }
            if (Schema::hasColumn('products', 'lifecycle_state')) {
                $record['lifecycle_state'] = 'draft';
            }
            if (Schema::hasColumn('products', 'notes')) {
                $record['notes'] = ! empty($payload['notes']) ? $payload['notes'] : 'Created as draft via StockMate AI Copilot.';
            }

            $productId = (int) DB::table('products')->insertGetId($record);
        }

        return [
            'created_type' => 'product_draft',
            'product_id' => $productId,
            'name' => (string) ($payload['name'] ?? 'Draft Product'),
            'code' => $code,
            'draft_only' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function executePurchaseDraft(AiActionProposal $proposal, AICopilotContext $context): array
    {
        $payload = $proposal->payload_json;
        $ref = 'PO-DRF-' . strtoupper(Str::random(6));
        $purchaseId = null;
        $itemsCreated = 0;

        if (Schema::hasTable('purchases')) {
            $supplierId = (int) ($payload['supplier_id'] ?? 0);
            $warehouseId = (int) ($payload['warehouse_id'] ?? 0);

            if (Schema::hasTable('suppliers')) {
                $ownedSupplier = DB::table('suppliers')->where('id', $supplierId)->where('tenant_id', $context->tenantId)->exists();
                if (! $ownedSupplier) {
                    throw new AccessDeniedHttpException('Selected supplier does not belong to your store.');
                }
            }
            if (Schema::hasTable('warehouses')) {
                $whQuery = DB::table('warehouses')->where('id', $warehouseId)->where('tenant_id', $context->tenantId);
                if (! empty($context->authorizedStoreIds) && Schema::hasColumn('warehouses', 'store_id') && ! $context->isSuperAdmin) {
                    $whQuery->whereIn('store_id', $context->authorizedStoreIds);
                }
                if (! $whQuery->exists()) {
                    throw new AccessDeniedHttpException('Selected warehouse is not authorized for your store.');
                }
            }

            $row = [
                'tenant_id' => $context->tenantId,
                'supplier_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'date' => (string) ($payload['date'] ?? now()->toDateString()),
                'reference_code' => $ref,
                'grand_total' => (float) ($payload['grand_total'] ?? 0),
                'paid_amount' => 0.0,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('purchases', 'notes')) {
                $row['notes'] = ! empty($payload['notes']) ? $payload['notes'] : 'Draft PO created via StockMate AI Copilot.';
            }
            if (Schema::hasColumn('purchases', 'status')) {
                $row['status'] = 3;
            }
            if (Schema::hasColumn('purchases', 'lifecycle_state')) {
                $row['lifecycle_state'] = 'draft';
            }
            $purchaseId = (int) DB::table('purchases')->insertGetId($row);

            if (Schema::hasTable('purchase_items') && ! empty($payload['items']) && is_array($payload['items'])) {
                foreach ($payload['items'] as $item) {
                    $productId = (int) ($item['product_id'] ?? 0);
                    $qty = (float) ($item['quantity'] ?? 0);
                    if ($productId <= 0 || $qty <= 0) {
                        continue;
                    }
                    $ownedProduct = DB::table('products')->where('id', $productId)->where('tenant_id', $context->tenantId)->first();
                    if (! $ownedProduct) {
                        throw new AccessDeniedHttpException("Product #{$productId} does not belong to your store.");
                    }
                    $unitCost = (float) ($item['unit_cost'] ?? 0);
                    $subTotal = (float) ($item['sub_total'] ?? round($unitCost * $qty, 2));
                    $unitVal = $ownedProduct->purchase_unit ?? ($ownedProduct->product_unit ?? 1);

                    DB::table('purchase_items')->insert([
                        'purchase_id' => $purchaseId,
                        'product_id' => $productId,
                        'product_cost' => $unitCost,
                        'net_unit_cost' => $unitCost,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 1,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'purchase_unit' => is_numeric($unitVal) ? (int) $unitVal : 1,
                        'quantity' => $qty,
                        'sub_total' => $subTotal,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $itemsCreated++;
                }
            }
        }

        return [
            'created_type' => 'purchase_draft',
            'purchase_id' => $purchaseId,
            'reference_code' => $ref,
            'grand_total' => (float) ($payload['grand_total'] ?? 0),
            'items_created' => $itemsCreated,
            'draft_only' => true,
        ];
    }

    private function resolveOrCreateCategoryId(string $tenantId, ?int $requestedCategoryId): int
    {
        if ($requestedCategoryId && Schema::hasTable('product_categories')) {
            $owned = DB::table('product_categories')
                ->where('id', $requestedCategoryId)
                ->where('tenant_id', $tenantId)
                ->value('id');
            if ($owned) {
                return (int) $owned;
            }
        }

        $existing = DB::table('product_categories')
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->value('id');
        if ($existing) {
            return (int) $existing;
        }

        $row = [
            'tenant_id' => $tenantId,
            'name' => 'General Drafts',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('product_categories', 'is_active')) {
            $row['is_active'] = 1;
        }

        return (int) DB::table('product_categories')->insertGetId($row);
    }

    private function resolveOptionalBrandId(string $tenantId, ?int $requestedBrandId): ?int
    {
        if (! Schema::hasTable('brands')) {
            return null;
        }

        if ($requestedBrandId) {
            $owned = DB::table('brands')
                ->where('id', $requestedBrandId)
                ->where('tenant_id', $tenantId)
                ->value('id');
            if ($owned) {
                return (int) $owned;
            }
        }

        $existing = DB::table('brands')->where('tenant_id', $tenantId)->orderBy('id')->value('id');

        return $existing ? (int) $existing : null;
    }

    private function resolveOrCreateUnitId(string $tenantId, ?int $requestedUnitId): int
    {
        if (! Schema::hasTable('units')) {
            return 1;
        }

        if ($requestedUnitId) {
            $owned = DB::table('units')
                ->where('id', $requestedUnitId)
                ->where(function ($q) use ($tenantId) {
                    $q->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
                })
                ->value('id');
            if ($owned) {
                return (int) $owned;
            }
        }

        $existing = DB::table('units')
            ->where(function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
            })
            ->orderByRaw('CASE WHEN tenant_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('id')
            ->value('id');
        if ($existing) {
            return (int) $existing;
        }

        $baseUnitId = 1;
        if (Schema::hasTable('base_units')) {
            $foundBase = DB::table('base_units')->orderBy('id')->value('id');
            $baseUnitId = $foundBase ? (int) $foundBase : (int) DB::table('base_units')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => 'Piece',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return (int) DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Piece',
            'short_name' => 'pc',
            'base_unit' => $baseUnitId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
