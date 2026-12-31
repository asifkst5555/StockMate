<?php

namespace App\Services\AI\Tools;

use App\Models\AI\AiActionProposal;
use App\Services\AI\Config\AIConfigurationService;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use App\Services\PlanFeatureService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProposeProductDraftTool implements AIToolInterface
{
    public function __construct(
        private readonly PlanFeatureService $planFeatureService,
        private readonly AIConfigurationService $configService,
    ) {
    }

    public function name(): string
    {
        return 'propose_product_draft';
    }

    public function description(): string
    {
        return 'Create a confirmation-required product draft proposal without immediately modifying the catalog.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name', 'product_price'],
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'Product name'],
                'code' => ['type' => 'string', 'description' => 'Optional SKU code'],
                'product_price' => ['type' => 'number', 'description' => 'Selling price (> 0)'],
                'product_cost' => ['type' => 'number', 'description' => 'Unit cost (>= 0)'],
                'stock_alert' => ['type' => 'number', 'description' => 'Low stock threshold'],
                'product_category_id' => ['type' => 'integer', 'description' => 'Optional authorized category ID'],
                'brand_id' => ['type' => 'integer', 'description' => 'Optional authorized brand ID'],
                'unit_id' => ['type' => 'integer', 'description' => 'Optional unit ID'],
                'notes' => ['type' => 'string'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_products', 'create_products'];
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

        $name = trim((string) ($arguments['name'] ?? ''));
        $price = isset($arguments['product_price']) && is_numeric($arguments['product_price'])
            ? round((float) $arguments['product_price'], 2)
            : 0.0;
        $cost = isset($arguments['product_cost']) && is_numeric($arguments['product_cost'])
            ? max(0.0, round((float) $arguments['product_cost'], 2))
            : 0.0;

        if ($name === '' || mb_strlen($name) > 150) {
            return new ToolResultDTO(false, $this->name(), [], '', 'Valid product name (1-150 chars) is required.');
        }
        if ($price <= 0) {
            return new ToolResultDTO(false, $this->name(), [], '', 'Selling price must be greater than zero.');
        }

        $code = trim((string) ($arguments['code'] ?? ''));
        if ($code === '') {
            $code = 'DRF-' . strtoupper(Str::random(6));
        }

        $categoryId = isset($arguments['product_category_id']) && is_numeric($arguments['product_category_id'])
            ? (int) $arguments['product_category_id']
            : null;
        if ($categoryId !== null && Schema::hasTable('product_categories')) {
            $ownedCat = DB::table('product_categories')->where('id', $categoryId)->where('tenant_id', $context->tenantId)->exists();
            if (! $ownedCat) {
                return new ToolResultDTO(false, $this->name(), [], '', 'Selected category does not belong to your store.');
            }
        }

        $brandId = isset($arguments['brand_id']) && is_numeric($arguments['brand_id'])
            ? (int) $arguments['brand_id']
            : null;
        if ($brandId !== null && Schema::hasTable('brands')) {
            $ownedBrand = DB::table('brands')->where('id', $brandId)->where('tenant_id', $context->tenantId)->exists();
            if (! $ownedBrand) {
                return new ToolResultDTO(false, $this->name(), [], '', 'Selected brand does not belong to your store.');
            }
        }

        $unitId = isset($arguments['unit_id']) && is_numeric($arguments['unit_id'])
            ? (int) $arguments['unit_id']
            : null;
        if ($unitId !== null && Schema::hasTable('units')) {
            $ownedUnit = DB::table('units')
                ->where('id', $unitId)
                ->where(fn ($q) => $q->where('tenant_id', $context->tenantId)->orWhereNull('tenant_id'))
                ->exists();
            if (! $ownedUnit) {
                return new ToolResultDTO(false, $this->name(), [], '', 'Selected unit does not belong to your store.');
            }
        }

        $payload = [
            'name' => $name,
            'code' => mb_substr($code, 0, 50),
            'product_price' => $price,
            'product_cost' => $cost,
            'stock_alert' => max(0, (int) ($arguments['stock_alert'] ?? 5)),
            'product_category_id' => $categoryId,
            'brand_id' => $brandId,
            'unit_id' => $unitId,
            'notes' => isset($arguments['notes']) ? mb_substr(trim((string) $arguments['notes']), 0, 500) : null,
            'draft_only' => true,
        ];

        $proposal = AiActionProposal::create([
            'tenant_id' => $context->tenantId,
            'store_id' => $context->storeId,
            'user_id' => $context->user->id,
            'agent_key' => 'product_assistant',
            'action_type' => 'create_product_draft',
            'title' => "Product Draft: {$name}",
            'summary' => sprintf(
                'Create draft product "%s" (SKU: %s, Price: %s%s, Cost: %s%s). Awaiting confirmation.',
                $name,
                $payload['code'],
                $context->currencySymbol,
                number_format($price, 2),
                $context->currencySymbol,
                number_format($cost, 2)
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
            "Product draft proposal {$proposal->uuid} created. Explicit user confirmation is required before saving."
        );
    }
}
