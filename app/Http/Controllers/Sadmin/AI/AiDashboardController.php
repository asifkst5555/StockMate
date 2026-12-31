<?php

namespace App\Http\Controllers\Sadmin\AI;

use App\Http\Controllers\AppBaseController;
use App\Http\Resources\AI\AiProviderResource;
use App\Models\AI\AiErrorLog;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Models\AI\AiUsageLog;
use App\Models\SadminSetting;
use App\Services\AI\Voice\LiveVoiceSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AiDashboardController extends AppBaseController
{
    public function index(): JsonResponse
    {
        $since30d = now()->subDays(30);
        $since24h = now()->subHours(24);

        $providers = AiProvider::with('models')->orderBy('id')->get();

        $total30d = AiUsageLog::where('created_at', '>=', $since30d)->count();
        $total24h = AiUsageLog::where('created_at', '>=', $since24h)->count();
        $tokensIn30d = (int) AiUsageLog::where('created_at', '>=', $since30d)->sum('tokens_in');
        $tokensOut30d = (int) AiUsageLog::where('created_at', '>=', $since30d)->sum('tokens_out');
        $cost30d = round((float) AiUsageLog::where('created_at', '>=', $since30d)->sum('estimated_cost_usd'), 4);
        $errors30d = AiUsageLog::where('created_at', '>=', $since30d)->where('status', AiUsageLog::STATUS_ERROR)->count();
        $fallbacks30d = AiUsageLog::where('created_at', '>=', $since30d)->where('fallback_used', true)->count();

        $latencies = AiUsageLog::where('created_at', '>=', $since30d)
            ->where('duration_ms', '>', 0)
            ->orderBy('duration_ms')
            ->pluck('duration_ms')
            ->all();
        $p95Latency = 0;
        if (! empty($latencies)) {
            $idx = (int) floor(0.95 * (count($latencies) - 1));
            $p95Latency = (int) $latencies[$idx];
        }

        $dailyTrend = AiUsageLog::select(
            DB::raw('DATE(created_at) as day'),
            DB::raw('COUNT(*) as requests'),
            DB::raw('SUM(tokens_in + tokens_out) as tokens'),
            DB::raw('SUM(estimated_cost_usd) as cost_usd')
        )
            ->where('created_at', '>=', $since30d)
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('day')
            ->get();

        $topTenants = AiUsageLog::select(
            'tenant_id',
            DB::raw('COUNT(*) as requests'),
            DB::raw('SUM(tokens_in + tokens_out) as tokens'),
            DB::raw('SUM(estimated_cost_usd) as cost_usd')
        )
            ->where('created_at', '>=', $since30d)
            ->whereNotNull('tenant_id')
            ->groupBy('tenant_id')
            ->orderByDesc('cost_usd')
            ->limit(10)
            ->get();

        $globalEnabled = SadminSetting::where('key', 'ai_copilot_enabled')->value('value');

        return $this->sendResponse([
            'ai_copilot_enabled' => $globalEnabled === null ? (bool) config('ai.enabled', true) : ($globalEnabled === '1' || $globalEnabled === 'true'),
            'kpis' => [
                'providers_total' => $providers->count(),
                'providers_active' => $providers->where('is_active', true)->count(),
                'providers_healthy' => $providers->where('is_active', true)->where('health_status', 'healthy')->count(),
                'models_active' => AiModel::where('is_active', true)->count(),
                'requests_24h' => $total24h,
                'requests_30d' => $total30d,
                'tokens_in_30d' => $tokensIn30d,
                'tokens_out_30d' => $tokensOut30d,
                'estimated_cost_30d_usd' => $cost30d,
                'error_rate_30d_pct' => $total30d > 0 ? round(($errors30d / $total30d) * 100, 2) : 0.0,
                'fallback_rate_30d_pct' => $total30d > 0 ? round(($fallbacks30d / $total30d) * 100, 2) : 0.0,
                'p95_latency_ms' => $p95Latency,
                'recent_errors_24h' => AiErrorLog::where('created_at', '>=', $since24h)->count(),
            ],
            'providers' => AiProviderResource::collection($providers),
            'voice_metrics' => app(LiveVoiceSessionService::class)->getMonitoringStats(),
            'daily_trend' => $dailyTrend,
            'top_tenants' => $topTenants,
        ], 'AI dashboard metrics retrieved successfully.');
    }
}
