# StockMate — Product Import Queue Implementation Safety Review

**Project:** StockMate Inventory & POS (Laravel 10.49.0 + React 18)  
**Document Type:** Second-Stage Deep Architecture & Safety Review  
**Subject:** Asynchronous Queue Worker Lifecycle, Tenancy Context Restoration & Idempotency  
**Audit Date:** November 29, 2026  
**Status:** **STRICTLY READ-ONLY ARCHITECTURAL REVIEW (NO SOURCE CODE MODIFIED)**

---

## 1. Executive Summary

This second-stage review builds upon `PRODUCT_IMPORT_QUEUE_SCALABILITY_AUDIT.md` to conduct a forensic safety review of the proposed queue-based chunk processing architecture for `ProductImport.php`. 

Specifically, this review investigates the deep interaction between **Laravel's asynchronous queue lifecycle**, **`stancl/tenancy` package internals**, the application's custom **`Multitenantable` Eloquent trait**, **store context restoration**, **idempotency across retries**, and **server worker supervision** in both local Docker and production environments.

### Core Architectural Finding
The application does **not** rely on standard Stancl route/domain identification in `routes/api.php`. Instead, StockMate implements a custom hybrid tenancy architecture:
1. Stancl's `QueueTenancyBootstrapper` only injects a tenant payload if `tenancy()->initialized` is already `true`.
2. Because `routes/api.php` does not use the `multi_tenant` identification middleware, `tenancy()->initialized` evaluates to **`false`** during incoming API requests!
3. Furthermore, the application's `Multitenantable` trait applies its global Eloquent scope solely when `Auth::hasUser()` is `true`.
4. In a background CLI worker (`php artisan queue:work`), **both `tenancy()->initialized` and `Auth::hasUser()` evaluate to `false`** by default.

Therefore, simply dispatching a queued job without an **Explicit Dual-Context Lifecycle Wrapper** would completely bypass multi-tenant isolation, causing orphaned products (`tenant_id = NULL`) and catastrophic cross-tenant warehouse/stock allocation errors.

---

## 2. Stancl Tenancy & Auth Lifecycle Inside Queued Jobs

### 1. Forensics of Installed Tenancy Packages & Middleware
- **Installed Package:** `stancl/tenancy` v3.8.
- **Bootstrapper:** `config/tenancy.php` lists `Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper::class`.
- **Bootstrapper Mechanism (`QueueTenancyBootstrapper.php` lines 144–159):**
  ```php
  public function getPayload(string $connection)
  {
      if (! tenancy()->initialized) {
          return []; // Returns empty array if tenancy is not active!
      }
      return ['tenant_id' => tenant()->getTenantKey()];
  }
  ```
- **The Gap:** Because API routes rely on Sanctum token authentication and `Multitenantable` rather than initializing Stancl's tenant session, `tenancy()->initialized` is `false`. When a job is pushed to the queue, `QueueTenancyBootstrapper` outputs an **empty payload `[]`**.
- **Worker Execution:** When the worker pops the job from the queue, `QueueTenancyBootstrapper::initializeTenancyForQueue($tenantId)` receives `null` and takes no action.

### 2. The `Multitenantable` Trait Limitation
In `app/Traits/Multitenantable.php`:
```php
static::addGlobalScope('tenant', function (Builder $builder) {
    if (Auth::hasUser()) {
        $builder->where($builder->getModel()->getTable() . '.tenant_id', Auth::user()->tenant_id);
    }
});

static::saving(function ($model) {
    if (Auth::hasUser() && empty($model->tenant_id)) {
        $model->tenant_id = Auth::user()->tenant_id;
    }
});
```
In a CLI queue worker, `Auth::hasUser()` evaluates to `false`. Without explicit intervention:
- Model queries run unconstrained across all tenants.
- Model saving events fail to populate `tenant_id`.

### 3. The Required Dual-Context Lifecycle Pattern
To guarantee 100% data isolation, the queued job must encapsulate both tenant and user IDs and execute an explicit **initialize-and-revert lifecycle**:

```php
class ProcessProductImportChunkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public string $tenantId;
    public int $userId;
    public int $storeId;
    public array $rows;

    public function __construct(string $tenantId, int $userId, int $storeId, array $rows)
    {
        $this->tenantId = $tenantId;
        $this->userId = $userId;
        $this->storeId = $storeId;
        $this->rows = $rows;
    }

    public function handle(): void
    {
        // 1. Initialize Stancl Tenancy context
        $tenant = \App\Models\MultiTenant::find($this->tenantId);
        if (!$tenant) {
            $this->fail(new \Exception("Tenant {$this->tenantId} not found"));
            return;
        }
        tenancy()->initialize($tenant);

        // 2. Initialize Laravel Auth context for Multitenantable trait
        $user = \App\Models\User::find($this->userId);
        if ($user) {
            \Illuminate\Support\Facades\Auth::login($user);
        }

        try {
            // 3. Execute business logic under full tenant isolation
            $this->processChunk();
        } finally {
            // 4. Guaranteed cleanup to prevent leakage into subsequent jobs in worker
            \Illuminate\Support\Facades\Auth::logout();
            if (tenancy()->initialized) {
                tenancy()->end();
            }
        }
    }
}
```

---

## 3. Store Context & Entity Resolution

In `ProductImport.php`:
```php
$warehouse = Warehouse::whereRaw('LOWER(name) = ?', [strtolower($purchaseStock['warehouse'])])->first();
$supplier = Supplier::whereRaw('LOWER(name) = ?', [strtolower($purchaseStock['supplier'])])->first();
```

### Critical Risks if Store Context is Lost
1. **Warehouse Collision:** If Tenant A and Tenant B both operate a warehouse named `"Main Warehouse"`, an unscoped query will select whichever record has the lowest primary key, crediting Tenant B's inventory to Tenant A!
2. **Dynamic Form Settings Bleed:** As verified in Phase B2, fields like `brand_id`, `order_tax`, and `barcode_symbol` can be configured store-wise. The queued job must explicitly receive `$storeId` so that dynamic validation and hidden-field preservation adhere to the calling store's configuration.

### Solution
With the Dual-Context Lifecycle Wrapper active, `Warehouse` and `Supplier` queries automatically inherit the global scope `WHERE tenant_id = Auth::user()->tenant_id`, guaranteeing zero cross-tenant warehouse collisions.

---

## 4. Tenant-Safe Product, Category, Brand & Unit Creation

### 1. Existing Behavior in `ProductImport.php`
- `ProductCategory::whereName($row[2])->first()`
- `Brand::whereName($row[3])->first()`
- If not found, lines 84 and 91 call:
  ```php
  $productCategory = ProductCategory::create(['name' => $row[2]]);
  $brand = Brand::create(['name' => $row[3]]);
  ```
- If `Auth::hasUser()` is `true`, `Multitenantable` automatically sets `tenant_id` on both models during the `saving` event.
- If `Auth::hasUser()` was `false`, `tenant_id` would be saved as `NULL` (corrupted global records).

### 2. MainProduct Two-Tier Safety
- Lines 115–126 query `MainProduct::where('name', $row[0])->first()`.
- With Auth restored, `MainProduct` queries and inserts are scoped strictly to the tenant.

---

## 5. Idempotency, Concurrency & Retry Safety

### 1. The Retry Disaster Scenario
If a queue worker runs out of memory or is killed by the OS (OOM) on row 80 of a 100-row chunk:
- Laravel's queue manager notices the job timeout and automatically retries the job (`attempts = 2`).
- On retry, `Product::where('code', $row[1])->exists()` hits row 1, which was already committed on attempt 1.
- `ProductImport` throws `Product Code ... is already exist` and crashes the entire retry!

### 2. Idempotent Processing Specification
To achieve true idempotency across worker crashes and retries:
1. **Pre-Row SKU Check / Upsert Logic:**
   Instead of throwing a fatal exception if a SKU exists:
   - Check if the existing SKU belongs to the **current import batch**. If so, it was already processed in an earlier attempt of this job; update or skip gracefully.
   - If the SKU existed **prior to the import batch starting**, log a duplicate conflict to the error manifest and continue to the next row.
2. **Chunk Transaction Scoping:**
   Do not commit row-by-row. Wrap each chunk of 100 rows in a single `DB::transaction()`. If the worker dies mid-chunk, the entire uncompleted chunk is rolled back cleanly by MySQL, allowing attempt 2 to restart from a clean slate.

### 3. Concurrency Locking
To prevent race conditions when cashiers or managers trigger simultaneous imports for the same store:
```php
$lock = \Illuminate\Support\Facades\Cache::lock("product_import_store_{$this->storeId}", 600);

if (! $lock->get()) {
    $this->release(30); // Release back to queue to retry after 30 seconds
    return;
}

try {
    $this->processChunk();
} finally {
    $lock->release();
}
```

---

## 6. Partial Failure Recovery & Error Manifest Design

### 1. Non-Aborting Architecture
Instead of rethrowing `UnprocessableEntityHttpException` when a row fails, the chunk worker must catch row-level exceptions and append an entry to `product_import_errors`:

```php
try {
    $this->importSingleRow($row, $rowIndex);
    $successfulRows++;
} catch (\Throwable $e) {
    $failedRows++;
    ProductImportError::create([
        'import_job_id' => $this->jobId,
        'row_number'    => $rowIndex,
        'product_code'  => $row[1] ?? 'UNKNOWN',
        'product_name'  => $row[0] ?? 'UNKNOWN',
        'error_reason'  => $e->getMessage(),
        'raw_payload'   => json_encode($row),
    ]);
}
```

### 2. The Failed Rows CSV Manifest
When the batch completes, the frontend presents an action button:
`[ Download 14 Skipped Rows (CSV) ]`
This exports an exact copy of the rejected rows with a prepended column `"Error Reason"`, allowing the user to correct spelling mistakes or missing units and re-upload only the corrected slice.

---

## 7. Queue Driver Comparison: Database vs. Redis

| Feature / Consideration | Database Driver (`QUEUE_CONNECTION=database`) | Redis Driver (`QUEUE_CONNECTION=redis`) |
| :--- | :--- | :--- |
| **Current Project Readiness** | **100% READY.** `jobs` and `failed_jobs` tables are migrated in MySQL. | **NOT READY.** PHP container lacks `phpredis` extension (`no_redis_ext`). No Redis container in Docker. |
| **Throughput Capacity** | ~500–1,000 jobs/minute (Plenty for catalog imports). | 50,000+ jobs/minute (Overkill for POS imports). |
| **Infrastructure Overhead** | Zero additional infrastructure. Uses existing MySQL 8.0. | Requires adding `redis:7-alpine` container and rebuilding PHP Dockerfile. |
| **Job Batching Support** | Native in Laravel (`job_batches` table). | Native in Laravel. |
| **Memory Consumption** | Uses MySQL buffer pool. | Consumes independent Redis RAM. |
| **Recommendation** | **STRONGLY RECOMMENDED FOR CURRENT STAGE.** | Defer until enterprise multi-region scaling. |

---

## 8. Docker & Production Supervisor Worker Specifications

### 1. Local Development Docker Configuration (`docker-compose.local.yml`)
To support background workers locally without running manual terminal commands:

```yaml
  queue-worker:
    build:
      context: .
      dockerfile: docker/php/Dockerfile
    container_name: digital_inventory_pos_queue_worker
    working_dir: /var/www/html
    volumes:
      - ./:/var/www/html
    depends_on:
      mysql:
        condition: service_healthy
    command: php artisan queue:work database --queue=default,imports --sleep=3 --tries=3 --timeout=300 --memory=256
    restart: unless-stopped
```

### 2. Production Supervisor Configuration (`/etc/supervisor/conf.d/stockmate-worker.conf`)
For production deployment (Hostinger VPS / Ubuntu / Debian):

```ini
[program:stockmate-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/stockmate/artisan queue:work database --queue=default,imports --sleep=3 --tries=3 --timeout=300 --memory=256
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/stockmate/storage/logs/worker.log
stopwaitsecs=3600
```
*Note: `stopwaitsecs=3600` ensures supervisor does not kill an active import worker during server deployments.*

---

## 9. Phased Implementation Roadmap & Safety Gates

```
                                    IMPLEMENTATION GATES
                                    
    +-------------------------------------------------------------------------------+
    | GATE 1: Infrastructure & Queue Driver Activation                              |
    | - Run php artisan queue:table & queue:batches-table in local dev.             |
    | - Verify QUEUE_CONNECTION=database in .env.                                   |
    | - Add queue-worker service to docker-compose.local.yml.                        |
    +-------------------------------------------------------------------------------+
                                            |
                                            v
    +-------------------------------------------------------------------------------+
    | GATE 2: Tenant-Bound Job & Batch Tracking Models                              |
    | - Create ProductImportBatch and ProductImportError models + migrations.       |
    | - Implement ProcessProductImportChunkJob with Dual-Context Lifecycle.         |
    | - Verify tenancy()->initialize() and Auth::login() unit tests.               |
    +-------------------------------------------------------------------------------+
                                            |
                                            v
    +-------------------------------------------------------------------------------+
    | GATE 3: Controller Refactoring & Error Manifest Generation                    |
    | - Refactor ProductAPIController::importProducts to dispatch chunked batch.    |
    | - Implement GET /api/import-products/{id}/status and failed-rows CSV stream.  |
    | - Ensure backward compatibility if queue worker is temporarily offline.       |
    +-------------------------------------------------------------------------------+
                                            |
                                            v
    +-------------------------------------------------------------------------------+
    | GATE 4: Frontend Modal Progress Bar & Failure Export                          |
    | - Update ImportProductFrom.js to poll batch status every 2 seconds.           |
    | - Render live progress percentage and "Download Failed Rows" button.         |
    +-------------------------------------------------------------------------------+
```

---

## 10. Final Verdict

### **REVIEW COMPLETE — SAFETY-VERIFIED ARCHITECTURAL SPECIFICATION**

**Key Verdict Conclusions:**
1. **Safety Clearance:** Converting to background queues is architecturally approved **provided** the Dual-Context Lifecycle Wrapper (`tenancy()->initialize()` + `Auth::login()`) is strictly implemented.
2. **Driver Clearance:** **`database` queue driver is approved**; Redis is rejected for the current milestone due to missing PHP extensions and container overhead.
3. **Zero Breaking Changes:** Implementation can be staged behind a feature flag or fallback to synchronous processing if the queue worker is offline.

*Strictly read-only audit. No source code, migrations, or database records were modified.*
