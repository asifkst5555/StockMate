<?php

namespace App\Services\AI\Tools;

use App\Models\AI\AiActionProposal;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\AI\Config\AIConfigurationService;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use App\Services\PlanFeatureService;

class ProposePurchaseDraftTool implements AIToolInterface
{
    public function __construct(
        private readonly ToolArgumentValidator $validator,
        private readonly PlanFeatureService $planFeatureService,
        private readonly AIConfigurationService $configService,
    ) {
    }

    public function name(): string
    {
        return 'propose_purchase_draft';
    }

    public function description(): string
    {
        return 'Prepare a confirmation-required purchase order draft without executing stock or financial mutations.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['supplier_id', 'items'],
            'properties' => [
                'supplier_id' => ['type' => 'integer'],
                'warehouse_id' => ['type' => 'integer'],
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['product_id', 'quantity'],
                        'properties' => [
                            'product_id' => ['type' => 'integer'],
                            'quantity' => ['type' => 'number'],
                            'unit_cost' => ['type' => 'number'],
                        ],
                    ],
                ],
                'notes' => ['type' => 'string'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_purchase', 'create_purchase'];
    }

    public function isMutating(): bool
    {
        return true;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        if (! $context->isSuperAdmin && ! $this->planFeatureService->hasFeature($context->user, 'ai_actions')) {
            return new ToolResultDTO(false, $this->name(), [], '', 'Your current subscription plan does not include AI Action Proposals (ai_actions).');
        }

        $supplierId = isset($arguments['supplier_id']) ? (int) $arguments['supplier_id'] : 0;
        $supplier = Supplier::withoutGlobalScopes()
            ->where('id', $supplierId)
            ->where('tenant_id', $context->tenantId)
            ->first();

        if (! $supplier) {
            return new ToolResultDTO(false, $this->name(), [], '', 'Selected supplier does not belong to your store.');
        }

        $scope = $this->validator->resolveWarehouseScope($arguments, $context);
        $warehouseId = $scope['warehouse_id'] ?? ($scope['warehouse_ids'][0] ?? null);
        if (! $warehouseId) {
            return new ToolResultDTO(false, $this->name(), [], '', 'No authorized warehouse available for purchase draft.');
        }

        $rawItems = is_array($arguments['items'] ?? null) ? $arguments['items'] : [];
        if (empty($rawItems)) {
            return new ToolResultDTO(false, $this->name(), [], '', 'At least one purchase item is required.');
        }

        $validatedItems = [];
        $estimatedTotal = 0.0;

        foreach (array_slice($rawItems, 0, 25) as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $qty = round((float) ($item['quantity'] ?? 0), 2);
            if ($productId <= 0 || $qty <= 0) {
                return new ToolResultDTO(false, $this->name(), [], '', 'Each purchase item requires a valid product_id and positive quantity.');
            }

            $product = Product::withoutGlobalScopes()
                ->where('id', $productId)
                ->where('tenant_id', $context->tenantId)
                ->first();

            if (! $product) {
                return new ToolResultDTO(false, $this->name(), [], '', "Product #{$productId} does not belong to your store.");
            }

            $unitCost = isset($item['unit_cost']) && is_numeric($item['unit_cost'])
                ? max(0.0, round((float) $item['unit_cost'], 2))
                : round((float) ($product->product_cost ?? 0), 2);

            $lineTotal = round($unitCost * $qty, 2);
            $estimatedTotal += $lineTotal;

            $validatedItems[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $qty,
                'unit_cost' => $unitCost,
                'sub_total' => $lineTotal,
            ];
        }

        $payload = [
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->name,
            'warehouse_id' => $warehouseId,
            'date' => now()->toDateString(),
            'items' => $validatedItems,
            'grand_total' => round($estimatedTotal, 2),
            'notes' => isset($arguments['notes']) ? mb_substr(trim((string) $arguments['notes']), 0, 500) : null,
            'lifecycle_state' => 'draft',
        ];

        $proposal = AiActionProposal::create([
            'tenant_id' => $context->tenantId,
            'store_id' => $context->storeId,
            'user_id' => $context->user->id,
            'agent_key' => 'purchase_agent',
            'action_type' => 'create_purchase_draft',
            'title' => "Purchase Draft: {$supplier->name}",
            'summary' => sprintf(
                'Create draft PO with %s (%d line items, Est. Total: %s%s). Awaiting confirmation.',
                $supplier->name,
                count($validatedItems),
                $context->currencySymbol,
                number_format($estimatedTotal, 2)
            ),
            'payload_json' => $payload,
            'status' => AiActionProposal::STATUS_PENDING,
            'expires_at' => now()->addMinutes($this->configService->actionTtlMinutes()),
        ]);

        return new ToolResultDTO(
            true,
            $this->name(),
            [
                'requires_confirmation' => true,
                'action_proposal' => [
                    'uuid' => $proposal->uuid,
                    'action_type' => $proposal->action_type,
                    'title' => $proposal->title,
                    'summary' => $proposal->summary,
                    'payload' => $payload,
                    'status' => $proposal->status,
                    'expires_at' => $proposal->expires_at?->toIso8601String(),
                ],
            ],
            "Purchase draft proposal {$proposal->uuid} created. Explicit user confirmation is required before saving."
        );
    }
}
