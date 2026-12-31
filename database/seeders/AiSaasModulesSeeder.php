<?php

namespace Database\Seeders;

use App\Models\SaasFeature;
use App\Models\SaasModule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AiSaasModulesSeeder extends Seeder
{
    public function run(): void
    {
        $module = SaasModule::updateOrCreate(
            ['key' => 'ai_suite'],
            [
                'category' => 'ai',
                'name' => 'StockMate AI Copilot Suite',
                'description' => 'Multi-provider AI Copilot assistant, safe action proposals, Bangla/English voice AI, and store custom instructions.',
                'icon' => 'robot',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 90,
            ]
        );

        $features = [
            'ai_copilot' => [
                'name' => 'AI Copilot Assistant',
                'description' => 'Floating animated AI Copilot drawer, streaming insights, conversation history, and deterministic read-only business tools.',
                'sort_order' => 1,
            ],
            'ai_actions' => [
                'name' => 'AI Safe Draft Actions',
                'description' => 'Confirmation-gated AI product and purchase draft creation.',
                'sort_order' => 2,
            ],
            'ai_voice' => [
                'name' => 'AI Bangla & English Voice',
                'description' => 'Voice-to-text microphone input and spoken audio responses in Bangla and English.',
                'sort_order' => 3,
            ],
            'ai_custom_instructions' => [
                'name' => 'AI Store Custom Instructions',
                'description' => 'Per-store persistent Copilot tone, instructions, and prompt customization.',
                'sort_order' => 4,
            ],
        ];

        $models = [];
        foreach ($features as $key => $meta) {
            $models[$key] = SaasFeature::updateOrCreate(
                ['key' => $key],
                [
                    'module_id' => $module->id,
                    'name' => $meta['name'],
                    'description' => $meta['description'],
                    'feature_type' => 'boolean',
                    'permission_keys' => [],
                    'default_enabled' => false,
                    'is_active' => true,
                    'sort_order' => $meta['sort_order'],
                ]
            );
        }

        $copilotId = $models['ai_copilot']->id;
        foreach (['ai_actions', 'ai_voice', 'ai_custom_instructions'] as $childKey) {
            DB::table('saas_feature_dependencies')->updateOrInsert(
                [
                    'feature_id' => $models[$childKey]->id,
                    'depends_on_feature_id' => $copilotId,
                ],
                [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}
