<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($publicPath = env('PUBLIC_PATH')) {
            $this->app->usePublicPath($publicPath);
        }

        if ($this->app->isLocal() && class_exists(\Barryvdh\LaravelIdeHelper\IdeHelperServiceProvider::class)) {
            $this->app->register(\Barryvdh\LaravelIdeHelper\IdeHelperServiceProvider::class);
        }

        $this->app->singleton(\App\Services\Lifecycle\LifecycleOrchestratorService::class, function ($app) {
            return new \App\Services\Lifecycle\LifecycleOrchestratorService(
                $app->make(\App\Services\Lifecycle\DependencyInspectorService::class),
                $app->make(\App\Services\Lifecycle\LifecycleAuditService::class),
                $app->make(\App\Services\Lifecycle\ApprovalWorkflowService::class),
                $app->make(\App\Services\PlanFeatureService::class),
                [
                    $app->make(\App\Services\Lifecycle\Handlers\CatalogLifecycleHandler::class),
                    $app->make(\App\Services\Lifecycle\Handlers\PartyLifecycleHandler::class),
                    $app->make(\App\Services\Lifecycle\Handlers\AccessAndTenantLifecycleHandler::class),
                    $app->make(\App\Services\Lifecycle\Handlers\InventoryLifecycleHandler::class),
                    $app->make(\App\Services\Lifecycle\Handlers\SaleLifecycleHandler::class),
                    $app->make(\App\Services\Lifecycle\Handlers\PurchaseLifecycleHandler::class),
                    $app->make(\App\Services\Lifecycle\Handlers\FinanceLifecycleHandler::class),
                ]
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Register global queue/bus middleware to enforce operational quiescence across all workers
        \Illuminate\Support\Facades\Bus::pipeThrough([
            \App\Jobs\Middleware\RestoreQuiescenceQueueMiddleware::class,
        ]);
    }
}
