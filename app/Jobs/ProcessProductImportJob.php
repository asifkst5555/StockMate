<?php

namespace App\Jobs;

use App\Models\ProductImport;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Services\ProductImportQueueService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProcessProductImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $importId;
    public ?string $tenantId;
    public int $userId;
    public int $storeId;

    public int $timeout = 180;
    public int $tries = 3;
    public array $backoff = [5, 15, 30];

    public function __construct(int $importId, ?string $tenantId, int $userId, int $storeId)
    {
        $this->importId = $importId;
        $this->tenantId = $tenantId;
        $this->userId = $userId;
        $this->storeId = $storeId;
        $this->timeout = (int) config('inventory.job_timeout', 180);
    }

    /**
     * Execute the product import job.
     */
    public function handle(): void
    {
        $import = ProductImport::withoutGlobalScopes()->find($this->importId);
        if (! $import || in_array($import->status, [ProductImport::STATUS_COMPLETED, ProductImport::STATUS_CANCELLED], true)) {
            return;
        }

        // 1. Resolve user without global scopes using explicit tenant_id and user_id
        $userQuery = User::withoutGlobalScopes()->where('id', $this->userId);
        if ($this->tenantId) {
            $userQuery->where('tenant_id', $this->tenantId);
        }
        $user = $userQuery->first();

        if (! $user) {
            $import->update([
                'status' => ProductImport::STATUS_FAILED,
                'error_summary' => "User {$this->userId} not found for tenant " . ($this->tenantId ?: 'unscoped'),
                'completed_at' => now(),
            ]);
            app(ProductImportQueueService::class)->cleanupImportFile($import);

            return;
        }

        // 2. Resolve store and verify membership at execution time
        $store = Store::withoutGlobalScopes()->find($this->storeId);
        if (! $store) {
            $import->update([
                'status' => ProductImport::STATUS_FAILED,
                'error_summary' => "Store {$this->storeId} not found",
                'completed_at' => now(),
            ]);
            app(ProductImportQueueService::class)->cleanupImportFile($import);

            return;
        }

        // Cross-tenant boundary check
        if ($store->tenant_id && $user->tenant_id && $store->tenant_id !== $user->tenant_id) {
            $import->update([
                'status' => ProductImport::STATUS_FAILED,
                'error_summary' => "Store {$this->storeId} does not belong to tenant {$user->tenant_id}",
                'completed_at' => now(),
            ]);
            app(ProductImportQueueService::class)->cleanupImportFile($import);

            return;
        }

        // Store access authorization check
        $isOwner = ((int) $store->user_id === (int) $user->id);
        $isAssigned = UserStore::where('user_id', $user->id)->where('store_id', $store->id)->exists();
        $isSuperAdmin = $user->hasRole(Role::SUPER_ADMIN);

        if (! $isOwner && ! $isAssigned && ! $isSuperAdmin) {
            $import->update([
                'status' => ProductImport::STATUS_FAILED,
                'error_summary' => "User {$this->userId} is not authorized for store {$this->storeId}",
                'completed_at' => now(),
            ]);
            app(ProductImportQueueService::class)->cleanupImportFile($import);

            return;
        }

        // 3. Acquire store-level atomic lock
        $lockKey = "product_import_store_{$this->storeId}";
        $lockTtl = 300; // 5 minutes
        $lock = Cache::lock($lockKey, $lockTtl);

        if (! $lock->get()) {
            // Lock active: another worker is importing for this store. Release back to queue with delay.
            $this->release(10);

            return;
        }

        // 4. Authenticate user to activate Multitenantable global scopes & saving hooks
        if (method_exists(Auth::guard(), 'login')) {
            Auth::guard()->login($user);
        } else {
            Auth::setUser($user);
        }

        try {
            // Mark import as processing
            $import->update([
                'status' => ProductImport::STATUS_PROCESSING,
                'started_at' => $import->started_at ?: now(),
            ]);

            // Execute chunked processing
            /** @var ProductImportQueueService $service */
            $service = app(ProductImportQueueService::class);
            $service->processImport($import, $lock, $user, $store);

        } catch (\Throwable $e) {
            Log::error('Product import queue processing failed: ' . $e->getMessage(), [
                'import_id' => $import->id,
                'tenant_id' => $user->tenant_id,
                'store_id'  => $store->id,
            ]);

            $import->refresh();
            if ($import->status !== ProductImport::STATUS_CANCELLED) {
                $import->update([
                    'status' => ProductImport::STATUS_FAILED,
                    'error_summary' => $e->getMessage(),
                    'completed_at' => now(),
                ]);
            }

            throw $e;
        } finally {
            // 5. Always reset Auth context to prevent leakage across job re-use
            if (method_exists(Auth::guard(), 'logout')) {
                Auth::guard()->logout();
            }
            Auth::forgetGuards();

            // 6. Always release atomic store lock
            $lock->forceRelease();
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(?\Throwable $exception): void
    {
        $import = ProductImport::withoutGlobalScopes()->find($this->importId);
        if ($import && $import->status !== ProductImport::STATUS_CANCELLED) {
            $import->update([
                'status' => ProductImport::STATUS_FAILED,
                'error_summary' => $exception ? $exception->getMessage() : 'Job failed terminally.',
                'completed_at' => now(),
            ]);

            app(ProductImportQueueService::class)->cleanupImportFile($import);
        }

        Cache::lock("product_import_store_{$this->storeId}")->forceRelease();
    }
}
