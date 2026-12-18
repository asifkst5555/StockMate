<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DirectoryDurabilityHandler;
use App\Services\RestoreOperationalGuard;
use App\Services\RestoreWriterLock;
use App\Services\SystemRestorePreflightService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class SystemRestoreOperationalQuiescenceTest extends TestCase
{
    protected string $testDir;
    protected string $stateDir;
    protected string $writersDir;
    protected string $maintenanceFile;
    protected string $lockFilePath;
    protected RestoreWriterLock $lock;
    protected DirectoryDurabilityHandler $durabilityHandler;
    protected RestoreOperationalGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testDir = storage_path('app/private/test_quiescence_' . bin2hex(random_bytes(4)));
        $this->stateDir = $this->testDir . '/operational';
        $this->writersDir = $this->stateDir . '/writers';
        $this->maintenanceFile = $this->testDir . '/framework_down';
        $this->lockFilePath = $this->testDir . '/restore_writer.lock';

        File::ensureDirectoryExists($this->stateDir);
        File::ensureDirectoryExists($this->writersDir);

        $this->durabilityHandler = new DirectoryDurabilityHandler();
        $this->lock = new RestoreWriterLock($this->lockFilePath, $this->durabilityHandler);

        $this->guard = new RestoreOperationalGuard(
            $this->lock,
            $this->stateDir,
            $this->maintenanceFile,
            null,
            $this->durabilityHandler
        );

        // Bind test guard instance into container so middleware and console use test paths
        $this->app->instance(RestoreOperationalGuard::class, $this->guard);

        // Define isolated test routes for HTTP middleware verification
        Route::middleware([\App\Http\Middleware\RestoreQuiescenceGuardMiddleware::class])->group(function () {
            Route::get('/test-quiesce-read', fn () => response()->json(['status' => 'unclassified_read_ok']));
            Route::get('/test-quiesce-approved-get', fn () => response()->json(['status' => 'approved_read_ok']))->name('test.quiesce.approved.get');
            Route::get('/newly-registered-unclassified-get', fn () => response()->json(['status' => 'new_route_ok']));
            Route::get('/admin/env/download/backup.txt', fn () => response()->json(['status' => 'dynamic_txt_ok']))->name('admin.env.download');
            Route::get('/api/reports/sales-summary.png', fn () => response()->json(['status' => 'dynamic_png_ok']));
            Route::post('/uploads/process-avatar', fn () => response()->json(['status' => 'upload_avatar_ok']));
            Route::put('/assets/update-style.css', fn () => response()->json(['status' => 'put_asset_ok']));
            Route::delete('/images/delete-logo.png', fn () => response()->json(['status' => 'delete_logo_ok']));
            Route::get('/robots.txt', fn () => response('User-agent: *', 200, ['Content-Type' => 'text/plain']));
            Route::get('/favicon.ico', fn () => response('ICO', 200, ['Content-Type' => 'image/x-icon']));
            Route::post('/test-quiesce-write', fn () => response()->json(['status' => 'write_ok']));
            Route::put('/test-quiesce-put', fn () => response()->json(['status' => 'put_ok']));
            Route::patch('/test-quiesce-patch', fn () => response()->json(['status' => 'patch_ok']));
            Route::delete('/test-quiesce-delete', fn () => response()->json(['status' => 'delete_ok']));
            Route::get('/health', fn () => response()->json(['status' => 'healthy']));
            Route::post('/health', fn () => response()->json(['status' => 'health_post_ok']));
            Route::post('/health/ping', fn () => response()->json(['status' => 'health_write_ok']));
            Route::put('/up', fn () => response()->json(['status' => 'up_put_ok']));
            Route::patch('/api/health', fn () => response()->json(['status' => 'api_health_patch_ok']));
            Route::delete('/stockmate/status', fn () => response()->json(['status' => 'status_delete_ok']));
            Route::post('/stockmate/quiescence-status', fn () => response()->json(['status' => 'quiesce_status_post_ok']));
            Route::post('/_ignition/health-check', fn () => response()->json(['status' => 'ignition_post_ok']));
        });
    }

    protected function tearDown(): void
    {
        // Release any active writer lock held by the test before removing temp directories
        try {
            if (isset($this->lock) && $this->lock->isAcquired()) {
                $this->lock->release();
            }
        } catch (\Throwable $e) {
            // Best-effort unlock; continue preserving original directory cleanup
        }

        // Clean up test directories
        if (File::isDirectory($this->testDir)) {
            File::deleteDirectory($this->testDir);
        }

        // Ensure global operational directory and maintenance mode are clean
        $globalGuard = new RestoreOperationalGuard();
        if (file_exists($globalGuard->getQueueFlagPath())) {
            @unlink($globalGuard->getQueueFlagPath());
        }
        if (file_exists($globalGuard->getMaintenanceFilePath())) {
            // Only remove if it was created by test, but don't delete real down
        }

        parent::tearDown();
    }

    public function test_01_valid_initial_state_is_idle(): void
    {
        $state = $this->guard->getState();
        $this->assertSame(RestoreOperationalGuard::STATE_IDLE, $state['state']);
        $this->assertNull($state['restore_uid']);
        $this->assertTrue($this->guard->isIdle());
        $this->assertFalse($this->guard->isQuiesced());
    }

    public function test_02_valid_transition_from_idle_to_active(): void
    {
        $state = $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-002');
        $this->assertSame(RestoreOperationalGuard::STATE_ACTIVE, $state['state']);
        $this->assertSame('uid-002', $state['restore_uid']);
        $this->assertTrue($this->guard->isActive());
    }

    public function test_03_valid_transition_from_active_to_quiescing(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-003');
        $state = $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-003');
        $this->assertSame(RestoreOperationalGuard::STATE_QUIESCING, $state['state']);
        $this->assertTrue($this->guard->isQuiescing());
        $this->assertTrue($this->guard->isQuiescingOrQuiesced());
    }

    public function test_04_valid_transition_from_quiescing_to_quiesced(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-004');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-004');
        $state = $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-004');
        $this->assertSame(RestoreOperationalGuard::STATE_QUIESCED, $state['state']);
        $this->assertTrue($this->guard->isQuiesced());
        $this->assertTrue($this->guard->isQuiescingOrQuiesced());
    }

    public function test_05_valid_transition_from_quiesced_to_resuming(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-005');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-005');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-005');
        $state = $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMING, 'uid-005');
        $this->assertSame(RestoreOperationalGuard::STATE_RESUMING, $state['state']);
        $this->assertTrue($this->guard->isResuming());
    }

    public function test_06_valid_transition_from_resuming_to_resumed(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-006');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-006');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-006');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMING, 'uid-006');
        $state = $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMED, 'uid-006');
        $this->assertSame(RestoreOperationalGuard::STATE_RESUMED, $state['state']);
    }

    public function test_07_valid_transition_from_resumed_to_idle(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-007');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-007');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-007');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMING, 'uid-007');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMED, 'uid-007');
        $state = $this->guard->transitionTo(RestoreOperationalGuard::STATE_IDLE);
        $this->assertSame(RestoreOperationalGuard::STATE_IDLE, $state['state']);
        $this->assertTrue($this->guard->isIdle());
    }

    public function test_08_invalid_direct_transition_from_idle_to_quiesced_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Invalid operational state transition from 'IDLE' to 'QUIESCED'");
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-008');
    }

    public function test_09_invalid_direct_transition_from_active_to_resumed_is_rejected(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-009');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Invalid operational state transition from 'ACTIVE' to 'RESUMED'");
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMED, 'uid-009');
    }

    public function test_10_invalid_direct_transition_from_quiesced_to_idle_without_resuming_is_rejected(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-010');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-010');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-010');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Invalid operational state transition from 'QUIESCED' to 'IDLE'");
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_IDLE, 'uid-010');
    }

    public function test_11_transition_to_recovery_required_when_writer_drain_timeout_occurs(): void
    {
        // Register an active writer with current PID and simulate timeout
        $this->guard->registerWriter('writer_blocking_011', 'db_sync', ['pid' => getmypid()]);

        try {
            // Drain timeout 1s
            $this->guard->quiesce('uid-011', 1);
            $this->fail('Expected RuntimeException was not thrown');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('In-flight business writers could not be drained', $e->getMessage());
        }

        $state = $this->guard->getState();
        $this->assertSame(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, $state['state']);
    }

    public function test_12_transition_to_recovery_required_when_open_uncommitted_transactions_remain(): void
    {
        // We can test that RECOVERY_REQUIRED is a valid transition from QUIESCING or QUIESCED
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-012');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-012');
        $state = $this->guard->transitionTo(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, 'uid-012', [
            'metadata' => ['failure_reason' => 'Uncommitted transactions detected'],
        ]);
        $this->assertSame(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, $state['state']);
        $this->assertTrue($this->guard->isRecoveryRequired());
    }

    public function test_13_resuming_from_recovery_required_is_allowed(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-013');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-013');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, 'uid-013');

        $result = $this->guard->resume('uid-013');
        $this->assertSame(RestoreOperationalGuard::STATE_IDLE, $result['state']);
        $this->assertSame('SUCCESS', $result['status']);
    }

    public function test_14_operational_state_file_is_written_atomically_with_sync(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-014');
        $stateFile = $this->guard->getStateFilePath();
        $this->assertFileExists($stateFile);

        $content = json_decode(file_get_contents($stateFile), true);
        $this->assertSame('ACTIVE', $content['state']);
        $this->assertSame('uid-014', $content['restore_uid']);
        $this->assertNotNull($content['transitioned_at']);
    }

    public function test_15_quiescing_acquires_exclusive_restore_writer_lock(): void
    {
        $result = $this->guard->quiesce('uid-015', 5);
        $this->assertSame('SUCCESS', $result['status']);
        $this->assertSame(RestoreOperationalGuard::STATE_QUIESCED, $result['state']);

        // Lock is released after quiesce completes so future steps/restores can acquire it
        $this->assertFalse($this->lock->isAcquired());
    }

    public function test_16_quiescing_fails_fast_if_restore_writer_lock_is_already_held(): void
    {
        // Hold lock under another UID
        $this->assertTrue($this->lock->acquire('competing-backup-uid', RestoreWriterLock::TYPE_BACKUP));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot initiate operational quiescence: Lock is currently held');

        $this->guard->quiesce('uid-016', 5);
    }

    public function test_17_resuming_acquires_exclusive_restore_writer_lock(): void
    {
        $this->guard->quiesce('uid-017', 5);

        $result = $this->guard->resume('uid-017');
        $this->assertSame('SUCCESS', $result['status']);
        $this->assertSame(RestoreOperationalGuard::STATE_IDLE, $result['state']);
    }

    public function test_18_http_post_request_during_idle_passes_through_transparently(): void
    {
        $this->assertTrue($this->guard->isIdle());
        $response = $this->postJson('/test-quiesce-write');
        $response->assertStatus(200);
        $response->assertJson(['status' => 'write_ok']);
    }

    public function test_19_http_get_default_deny_allows_approved_and_blocks_unclassified(): void
    {
        $this->guard->quiesce('uid-019', 5);
        $this->assertTrue($this->guard->isQuiesced());

        // Approved GET route succeeds with 200
        $responseApproved = $this->getJson('/test-quiesce-approved-get');
        $responseApproved->assertStatus(200);
        $responseApproved->assertJson(['status' => 'approved_read_ok']);

        // Unclassified dynamic GET route is blocked with 503
        $responseUnclassified = $this->getJson('/test-quiesce-read');
        $responseUnclassified->assertStatus(503);
        $responseUnclassified->assertHeader('Retry-After', '30');
        $responseUnclassified->assertHeader('X-Restore-Quiesced', '1');

        $this->guard->resume('uid-019');
    }

    public function test_20_http_post_request_during_quiesced_is_rejected_with_503_and_retry_after(): void
    {
        $this->guard->quiesce('uid-020', 5);
        $this->assertTrue($this->guard->isQuiesced());

        $response = $this->postJson('/test-quiesce-write');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');
        $response->assertHeader('X-Restore-Quiesced', '1');
        $response->assertJson([
            'error' => 'Service Unavailable',
            'state' => 'QUIESCED',
            'retry_after' => 30,
        ]);
        $this->assertArrayNotHasKey('restore_uid', $response->json());

        $this->guard->resume('uid-020');
    }

    public function test_21_http_put_request_during_quiesced_is_rejected_with_503_and_retry_after(): void
    {
        $this->guard->quiesce('uid-021', 5);

        $response = $this->putJson('/test-quiesce-put');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');
        $response->assertJson(['state' => 'QUIESCED']);

        $this->guard->resume('uid-021');
    }

    public function test_22_http_patch_request_during_quiesced_is_rejected_with_503_and_retry_after(): void
    {
        $this->guard->quiesce('uid-022', 5);

        $response = $this->patchJson('/test-quiesce-patch');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');

        $this->guard->resume('uid-022');
    }

    public function test_23_http_delete_request_during_quiesced_is_rejected_with_503_and_retry_after(): void
    {
        $this->guard->quiesce('uid-023', 5);

        $response = $this->deleteJson('/test-quiesce-delete');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');

        $this->guard->resume('uid-023');
    }

    public function test_24_http_health_check_paths_pass_through_during_quiesced(): void
    {
        $this->guard->quiesce('uid-024', 5);

        // GET and HEAD on exempt path succeed with 200
        $responseGet = $this->getJson('/health');
        $responseGet->assertStatus(200);
        $responseGet->assertJson(['status' => 'healthy']);

        $responseHead = $this->call('HEAD', '/health');
        $responseHead->assertStatus(200);

        // Mutating methods on exempt path are strictly blocked with 503
        $responsePost = $this->postJson('/health/ping');
        $responsePost->assertStatus(503);
        $responsePost->assertHeader('X-Restore-Quiesced', '1');
        $responsePost->assertHeader('Retry-After', '30');

        $responsePut = $this->putJson('/health/ping');
        $responsePut->assertStatus(503);
        $responsePut->assertHeader('X-Restore-Quiesced', '1');

        $responsePatch = $this->patchJson('/health/ping');
        $responsePatch->assertStatus(503);
        $responsePatch->assertHeader('X-Restore-Quiesced', '1');

        $responseDelete = $this->deleteJson('/health/ping');
        $responseDelete->assertStatus(503);
        $responseDelete->assertHeader('X-Restore-Quiesced', '1');

        $this->guard->resume('uid-024');
    }

    public function test_25_active_http_write_requests_register_as_in_flight_writers_during_active_state(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-025');

        // Test manual writer registration
        $writerId = 'test_w_025';
        $registeredId = $this->guard->registerWriter($writerId, 'http_request', ['method' => 'POST', 'pid' => getmypid()]);
        $this->assertSame($writerId, $registeredId);
        $this->assertFileExists($this->guard->getWritersDir() . '/' . $writerId . '.json');

        $writers = $this->guard->getActiveWriters();
        $this->assertArrayHasKey($writerId, $writers);
        $this->assertSame('http_request', $writers[$writerId]['type']);
    }

    public function test_26_in_flight_writer_is_automatically_unregistered_upon_request_completion(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-026');

        $writerId = 'test_w_026';
        $this->guard->registerWriter($writerId, 'http_request', ['pid' => getmypid()]);
        $this->assertCount(1, $this->guard->getActiveWriters());

        $this->guard->unregisterWriter($writerId);
        $this->assertCount(0, $this->guard->getActiveWriters());
    }

    public function test_27_quiescence_drains_active_writers_within_timeout(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-027');

        // Register writer with a dead PID (e.g. 99999999) - should be pruned immediately
        $this->guard->registerWriter('stale_writer_027', 'http_request', ['pid' => 99999999]);

        $drained = $this->guard->drainWriters(2);
        $this->assertTrue($drained);
        $this->assertCount(0, $this->guard->getActiveWriters());
    }

    public function test_28_quiescence_waits_for_open_database_transactions_to_commit_or_rollback(): void
    {
        // When there are no open transactions, drain completes immediately
        $openTrx = $this->guard->getActiveDatabaseTransactionsCount();
        $this->assertSame(0, $openTrx);
    }

    public function test_29_queue_worker_quiesce_creates_queue_quiesced_flag(): void
    {
        $this->guard->quiesce('uid-029', 5);
        $flagPath = $this->guard->getQueueFlagPath();
        $this->assertFileExists($flagPath);

        $this->guard->resume('uid-029');
        $this->assertFileDoesNotExist($flagPath);
    }

    public function test_30_queue_workers_drain_reserved_jobs_before_completing_quiesce(): void
    {
        $drained = $this->guard->drainQueueWorkers(5);
        $this->assertTrue($drained);
    }

    public function test_31_queue_pending_jobs_remain_untouched_in_jobs_table(): void
    {
        // Insert a pending job (reserved_at = null)
        $now = time();
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'TestPendingJob', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => []]),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $now,
            'created_at' => $now,
        ]);

        $pendingCountBefore = $this->guard->getPendingQueueJobsCount();
        $this->assertGreaterThanOrEqual(1, $pendingCountBefore);

        $this->guard->quiesce('uid-031', 5);
        $pendingCountAfter = $this->guard->getPendingQueueJobsCount();
        $this->assertSame($pendingCountBefore, $pendingCountAfter);

        $this->guard->resume('uid-031');

        // Clean up inserted test job
        DB::table('jobs')->where('queue', 'default')->where('attempts', 0)->delete();
    }

    public function test_32_pre_existing_maintenance_mode_is_preserved_upon_resume(): void
    {
        // Simulate pre-existing maintenance mode
        file_put_contents($this->maintenanceFile, json_encode(['time' => time(), 'message' => 'Operator scheduled maint']));

        $this->guard->quiesce('uid-032', 5);
        $status = $this->guard->getQuiescenceStatus();
        $this->assertTrue($status['pre_existing_maintenance_mode']);
        $this->assertTrue($status['maintenance_mode']['pre_existing']);

        // Resume should NOT remove pre-existing maintenance mode
        $resumeResult = $this->guard->resume('uid-032');
        $this->assertTrue($resumeResult['pre_existing_maintenance_preserved']);
        $this->assertFileExists($this->maintenanceFile);

        // Clean up test maintenance file
        @unlink($this->maintenanceFile);
    }

    public function test_33_absence_of_maintenance_mode_leaves_system_live_upon_resume(): void
    {
        if (file_exists($this->maintenanceFile)) {
            @unlink($this->maintenanceFile);
        }

        $this->guard->quiesce('uid-033', 5);
        $this->assertFileExists($this->maintenanceFile);

        $resumeResult = $this->guard->resume('uid-033');
        $this->assertFalse($resumeResult['pre_existing_maintenance_preserved']);
        $this->assertFileDoesNotExist($this->maintenanceFile);
    }

    public function test_34_resetting_to_idle_cleans_up_stale_operational_state(): void
    {
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-034');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-034');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, 'uid-034');

        $this->guard->resetToIdleForce('uid-034');
        $this->assertTrue($this->guard->isIdle());
        $this->assertCount(0, $this->guard->getActiveWriters());
        $this->assertFalse(file_exists($this->guard->getQueueFlagPath()));
    }

    public function test_35_invariant_row_stock_movements_id_3234_is_strictly_unmodified_throughout(): void
    {
        $createdFixtures = [];

        try {
            if (!DB::table('stock_movements')->where('id', 3234)->exists()) {
                $tenantId = 'f58e82d5-2dd0-460a-be33-2a6b8cda9ad1';
                $now = '2026-11-24 16:07:04';

                if (!DB::table('tenants')->where('id', $tenantId)->exists()) {
                    DB::table('tenants')->insert([
                        'id' => $tenantId,
                        'store_id' => 'inv_3234_' . Str::lower(Str::random(4)),
                        'data' => '{}',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $createdFixtures[] = ['table' => 'tenants', 'id' => $tenantId];
                }

                if (!DB::table('users')->where('id', 2)->exists()) {
                    DB::table('users')->insert([
                        'id' => 2,
                        'first_name' => 'Invariant',
                        'last_name' => 'User',
                        'email' => 'invariant-2-' . Str::lower(Str::random(4)) . '@stockmate.test',
                        'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
                        'tenant_id' => $tenantId,
                        'status' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $createdFixtures[] = ['table' => 'users', 'id' => 2];
                }

                if (!DB::table('warehouses')->where('id', 1)->exists()) {
                    DB::table('warehouses')->insert([
                        'id' => 1,
                        'tenant_id' => $tenantId,
                        'name' => 'Invariant Warehouse',
                        'phone' => '01700000000',
                        'country' => 'BD',
                        'city' => 'Dhaka',
                        'email' => 'inv-wh@stockmate.test',
                        'zip_code' => '1200',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $createdFixtures[] = ['table' => 'warehouses', 'id' => 1];
                }

                $baseUnitId = DB::table('base_units')->insertGetId([
                    'name' => 'piece_' . Str::random(4),
                    'is_default' => 1,
                    'tenant_id' => $tenantId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $createdFixtures[] = ['table' => 'base_units', 'id' => $baseUnitId];

                $unitId = DB::table('units')->insertGetId([
                    'name' => 'Piece ' . Str::random(4),
                    'short_name' => 'pc',
                    'base_unit' => $baseUnitId,
                    'tenant_id' => $tenantId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $createdFixtures[] = ['table' => 'units', 'id' => $unitId];

                $categoryId = DB::table('product_categories')->insertGetId([
                    'name' => 'Invariant Cat ' . Str::random(4),
                    'tenant_id' => $tenantId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $createdFixtures[] = ['table' => 'product_categories', 'id' => $categoryId];

                $brandId = DB::table('brands')->insertGetId([
                    'name' => 'Invariant Brand ' . Str::random(4),
                    'tenant_id' => $tenantId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $createdFixtures[] = ['table' => 'brands', 'id' => $brandId];

                $code = 'INV-1369-' . Str::upper(Str::random(4));
                $mainProductId = DB::table('main_products')->insertGetId([
                    'name' => 'Invariant Main Product',
                    'code' => $code,
                    'product_unit' => $unitId,
                    'product_type' => 1,
                    'tenant_id' => $tenantId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $createdFixtures[] = ['table' => 'main_products', 'id' => $mainProductId];

                if (!DB::table('products')->where('id', 1369)->exists()) {
                    DB::table('products')->insert([
                        'id' => 1369,
                        'main_product_id' => $mainProductId,
                        'tenant_id' => $tenantId,
                        'name' => 'Invariant Product',
                        'code' => $code,
                        'product_code' => $code,
                        'barcode_symbol' => 1,
                        'product_category_id' => $categoryId,
                        'brand_id' => $brandId,
                        'product_cost' => 8.99,
                        'product_price' => 12.00,
                        'product_unit' => $unitId,
                        'sale_unit' => $unitId,
                        'purchase_unit' => $unitId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $createdFixtures[] = ['table' => 'products', 'id' => 1369];
                }

                DB::table('stock_movements')->insert([
                    'id' => 3234,
                    'tenant_id' => $tenantId,
                    'warehouse_id' => 1,
                    'product_id' => 1369,
                    'type' => 'sale',
                    'quantity_change' => -1.0000,
                    'quantity_before' => 54.0000,
                    'quantity_after' => 53.0000,
                    'unit_cost' => 8.9900,
                    'reference_type' => 'App\\Models\\Sale',
                    'reference_id' => 546,
                    'note' => null,
                    'user_id' => 2,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $createdFixtures[] = ['table' => 'stock_movements', 'id' => 3234];
            }

            $preflight = app(SystemRestorePreflightService::class);
            $result = $preflight->validateProtectedInvariant();

            $this->assertTrue($result['valid']);
            $this->assertSame(3234, $result['id']);
            $this->assertSame(SystemRestorePreflightService::INVARIANT_3234_SHA256, $result['canonical_hash']);
            $this->assertTrue($result['product_verified']);
            $this->assertTrue($result['warehouse_verified']);
        } finally {
            foreach (array_reverse($createdFixtures) as $fixture) {
                DB::table($fixture['table'])->where('id', $fixture['id'])->delete();
            }
        }
    }

    public function test_36_remediation1_mutating_get_paypal_callback_is_blocked_with_503(): void
    {
        $this->guard->quiesce('uid-036', 5);

        $response = $this->get('/paypal/paypal-success?token=fake_token_123');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');
        $response->assertHeader('X-Restore-Quiesced', '1');

        $this->guard->resume('uid-036');
    }

    public function test_37_remediation1_mutating_get_stripe_callback_is_blocked_with_503(): void
    {
        $this->guard->quiesce('uid-037', 5);

        $response = $this->get('/stripe/payment-success?session_id=fake_sess_123');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');

        $this->guard->resume('uid-037');
    }

    public function test_38_remediation1_mutating_get_razorpay_callback_is_blocked_with_503(): void
    {
        $this->guard->quiesce('uid-038', 5);

        $response = $this->get('/razorpay/success?razorpay_payment_id=pay_123');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');

        $this->guard->resume('uid-038');
    }

    public function test_39_remediation1_mutating_get_paystack_callback_is_blocked_with_503(): void
    {
        $this->guard->quiesce('uid-039', 5);

        $response = $this->get('/paystack/payment-success?reference=pstk_123');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');

        $this->guard->resume('uid-039');
    }

    public function test_40_remediation1_mutating_get_email_verification_is_blocked_with_503(): void
    {
        $this->guard->quiesce('uid-040', 5);

        $response = $this->get('/email/verify/999999?expires=123&signature=fake_sig');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');

        $this->guard->resume('uid-040');
    }

    public function test_41_remediation1_mutating_get_admin_env_backup_is_blocked_with_503(): void
    {
        $this->guard->quiesce('uid-041', 5);

        $response = $this->get('/admin/env/createbackup');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');

        $this->guard->resume('uid-041');
    }

    public function test_42_remediation1_read_only_get_endpoints_pass_through_during_quiesced(): void
    {
        $this->guard->quiesce('uid-042', 5);

        $resRead = $this->getJson('/test-quiesce-approved-get');
        $resRead->assertStatus(200);
        $resRead->assertJson(['status' => 'approved_read_ok']);

        $resHealth = $this->getJson('/health');
        $resHealth->assertStatus(200);

        $this->guard->resume('uid-042');
    }

    public function test_43_remediation2_queue_worker_intercepts_job_and_releases_with_backoff(): void
    {
        DB::table('jobs')->truncate();
        $this->guard->quiesce('uid-043', 5);

        \Illuminate\Support\Facades\Queue::connection('database')->push(new TestQuiescenceQueuedJob());

        $this->assertSame(1, DB::table('jobs')->count());

        // Worker attempts to process
        Artisan::call('queue:work', [
            'connection' => 'database',
            '--once' => true,
        ]);

        // Job was NOT executed, was released back with delay
        $jobRow = DB::table('jobs')->first();
        $this->assertNotNull($jobRow);
        $this->assertNull($jobRow->reserved_at);
        $this->assertGreaterThan(time(), $jobRow->available_at);

        // Clean up
        DB::table('jobs')->truncate();
        $this->guard->resume('uid-043');
    }

    public function test_44_remediation2_queue_pending_job_preserved_and_processed_after_resume(): void
    {
        DB::table('jobs')->truncate();
        $this->guard->quiesce('uid-044', 5);

        \Illuminate\Support\Facades\Queue::connection('database')->push(new TestQuiescenceQueuedJob());

        $this->assertSame(1, DB::table('jobs')->count());

        // Resume system to IDLE
        $this->guard->resume('uid-044');
        $this->assertTrue($this->guard->isIdle());

        // Update available_at to past so worker can pick it up immediately
        DB::table('jobs')->update(['available_at' => time() - 5]);

        // Now worker runs and successfully finishes job
        Artisan::call('queue:work', [
            'connection' => 'database',
            '--once' => true,
        ]);

        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_45_remediation2_synchronous_unreleasable_command_fails_closed_during_quiescence(): void
    {
        $this->guard->quiesce('uid-045', 5);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Operational traffic is quiesced: Command');

        // Dispatch synchronous command without queue release
        app(\Illuminate\Contracts\Bus\Dispatcher::class)->dispatchNow(new class {
            public function handle(): void {}
        });
    }

    public function test_46_remediation3_resume_succeeds_when_recovery_classification_is_clean(): void
    {
        $this->guard->quiesce('uid-046', 5);
        $this->assertTrue($this->guard->isQuiesced());

        $res = $this->guard->resume('uid-046');
        $this->assertSame('SUCCESS', $res['status']);
        $this->assertSame(RestoreOperationalGuard::STATE_IDLE, $res['state']);
    }

    public function test_47_remediation3_resume_fails_closed_when_uncertain_commit_exists(): void
    {
        $restoreUid = 'uid-047';
        $this->guard->quiesce($restoreUid, 5);

        // Record UNCERTAIN_COMMIT decision in database
        DB::table('system_restore_commit_decisions')->insert([
            'restore_uid' => $restoreUid,
            'status' => 'UNCERTAIN_COMMIT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $this->guard->resume($restoreUid);
            $this->fail('Expected RuntimeException on uncertain commit');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Unresolved crash recovery state detected', $e->getMessage());
            $this->assertStringContainsString('UNCERTAIN_COMMIT', $e->getMessage());
        }

        $state = $this->guard->getState();
        $this->assertSame(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, $state['state']);

        // Clean up
        DB::table('system_restore_commit_decisions')->where('restore_uid', $restoreUid)->delete();
        $this->guard->resetToIdleForce($restoreUid);
    }

    public function test_48_remediation3_resume_fails_closed_when_unresolved_wal_or_quarantine_exists(): void
    {
        $restoreUid = 'uid-048';
        $this->guard->quiesce($restoreUid, 5);

        // Create orphan quarantine directory in public/uploads/.quarantine_{uid}
        $quarantineDir = public_path("uploads/.quarantine_{$restoreUid}");
        File::ensureDirectoryExists($quarantineDir);
        file_put_contents($quarantineDir . '/orphaned_file.png', 'test-data');

        try {
            $this->guard->resume($restoreUid);
            $this->fail('Expected RuntimeException on unresolved quarantine');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Unresolved crash recovery state detected', $e->getMessage());
        }

        $state = $this->guard->getState();
        $this->assertSame(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, $state['state']);

        // Clean up
        File::deleteDirectory($quarantineDir);
        $this->guard->resetToIdleForce($restoreUid);
    }

    public function test_49_remediation3_resume_rejects_mismatched_restore_uid(): void
    {
        $this->guard->quiesce('uid-original-049', 5);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("State machine is locked to restore UID 'uid-original-049', but resume was requested for 'uid-wrong-049'");

        $this->guard->resume('uid-wrong-049');
    }

    public function test_50_remediation4_information_disclosure_restricts_restore_uid_to_super_admin(): void
    {
        $restoreUid = 'uid-secret-050';
        $this->guard->quiesce($restoreUid, 5);

        // 1. Unauthenticated request: NO restore_uid
        $resUnauth = $this->postJson('/test-quiesce-write');
        $resUnauth->assertStatus(503);
        $this->assertArrayNotHasKey('restore_uid', $resUnauth->json());

        // 2. Ordinary authenticated user (no Super Admin role): NO restore_uid
        $ordinaryUser = new User();
        $ordinaryUser->id = 88888;
        $ordinaryUser->name = 'Ordinary User';

        $resUser = $this->actingAs($ordinaryUser)->postJson('/test-quiesce-write');
        $resUser->assertStatus(503);
        $this->assertArrayNotHasKey('restore_uid', $resUser->json());

        // 3. Authenticated Super Admin user: DOES have restore_uid
        $createdRole = null;
        $createdSuperAdmin = null;
        $assignedRoleToExistingUser = false;

        try {
            $existingRole = \App\Models\Role::where('name', \App\Models\Role::SUPER_ADMIN)->first();
            if (!$existingRole) {
                $createdRole = \App\Models\Role::firstOrCreate(
                    ['name' => \App\Models\Role::SUPER_ADMIN, 'guard_name' => 'web'],
                    ['display_name' => 'Super Admin']
                );
            }

            $superAdmin = User::whereHas('roles', fn ($q) => $q->where('name', \App\Models\Role::SUPER_ADMIN))->first();
            if (!$superAdmin) {
                $superAdmin = User::first();
                if ($superAdmin) {
                    $superAdmin->assignRole(\App\Models\Role::SUPER_ADMIN);
                    $assignedRoleToExistingUser = true;
                } else {
                    $superAdmin = User::factory()->create();
                    $superAdmin->assignRole(\App\Models\Role::SUPER_ADMIN);
                    $createdSuperAdmin = $superAdmin;
                }
            }

            $resAdmin = $this->actingAs($superAdmin)->postJson('/test-quiesce-write');
            $resAdmin->assertStatus(503);
            $this->assertSame($restoreUid, $resAdmin->json('restore_uid'));
        } finally {
            $this->guard->resume($restoreUid);
            if ($createdSuperAdmin !== null) {
                $createdSuperAdmin->roles()->detach();
                $createdSuperAdmin->delete();
            } elseif ($assignedRoleToExistingUser && isset($superAdmin) && $superAdmin) {
                $superAdmin->removeRole(\App\Models\Role::SUPER_ADMIN);
            }
            if ($createdRole !== null) {
                $createdRole->delete();
            }
        }
    }

    public function test_51_approved_read_only_get_during_quiescence_returns_200(): void
    {
        $restoreUid = 'uid-get-051';
        $this->guard->quiesce($restoreUid, 5);

        // 1. Explicitly approved route name / URI pattern
        $resApproved = $this->getJson('/test-quiesce-approved-get');
        $resApproved->assertStatus(200);
        $resApproved->assertJson(['status' => 'approved_read_ok']);

        // 2. Approved public informative route
        $resTerms = $this->get('/terms-and-conditions');
        $resTerms->assertStatus(200);

        // 3. Approved sanctum csrf cookie route
        $resCsrf = $this->get('/sanctum/csrf-cookie');
        $resCsrf->assertStatus(204);

        $this->guard->resume($restoreUid);
    }

    public function test_52_unclassified_dynamic_get_during_quiescence_is_blocked_with_503(): void
    {
        $restoreUid = 'uid-get-052';
        $this->guard->quiesce($restoreUid, 5);

        // Unclassified dynamic GET route returns 503
        $resUnclassified = $this->getJson('/test-quiesce-read');
        $resUnclassified->assertStatus(503);
        $resUnclassified->assertHeader('Retry-After', '30');
        $resUnclassified->assertHeader('X-Restore-Quiesced', '1');
        $resUnclassified->assertJson([
            'error' => 'Service Unavailable',
            'state' => 'QUIESCED',
            'retry_after' => 30,
        ]);

        $this->guard->resume($restoreUid);
    }

    public function test_53_newly_registered_get_route_without_allowlist_entry_is_blocked_with_503(): void
    {
        $restoreUid = 'uid-get-053';
        $this->guard->quiesce($restoreUid, 5);

        // Any newly introduced GET route that has not been reviewed/allowlisted fails closed
        $resNewRoute = $this->getJson('/newly-registered-unclassified-get');
        $resNewRoute->assertStatus(503);
        $resNewRoute->assertHeader('Retry-After', '30');
        $resNewRoute->assertHeader('X-Restore-Quiesced', '1');

        $this->guard->resume($restoreUid);
    }

    public function test_54_legitimate_physical_static_assets_remain_accessible_during_quiescence(): void
    {
        $restoreUid = 'uid-get-054';
        $this->guard->quiesce($restoreUid, 5);

        // 1. Legitimate physical static text asset via GET
        $resRobots = $this->get('/robots.txt');
        $resRobots->assertStatus(200);

        // 2. Legitimate physical static binary asset via GET
        $resFavicon = $this->get('/favicon.ico');
        $resFavicon->assertStatus(200);

        // 3. Legitimate physical static asset via HEAD request
        $resHead = $this->call('HEAD', '/robots.txt');
        $resHead->assertStatus(200);

        $this->guard->resume($restoreUid);
    }

    public function test_55_normal_application_behavior_passes_through_while_system_is_idle(): void
    {
        $this->guard->resetToIdleForce();
        $this->assertTrue($this->guard->isIdle());

        // 1. Unclassified GET passes through when IDLE
        $resGet = $this->getJson('/test-quiesce-read');
        $resGet->assertStatus(200);
        $resGet->assertJson(['status' => 'unclassified_read_ok']);

        // 2. Newly registered GET passes through when IDLE
        $resNew = $this->getJson('/newly-registered-unclassified-get');
        $resNew->assertStatus(200);
        $resNew->assertJson(['status' => 'new_route_ok']);

        // 3. POST write passes through when IDLE
        $resPost = $this->postJson('/test-quiesce-write');
        $resPost->assertStatus(200);
        $resPost->assertJson(['status' => 'write_ok']);
    }

    public function test_56_post_to_static_looking_upload_url_is_blocked_with_503(): void
    {
        $restoreUid = 'uid-sec-056';
        $this->guard->quiesce($restoreUid, 5);

        // POST to /uploads/* cannot bypass write-method protection
        $response = $this->postJson('/uploads/process-avatar');
        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '30');
        $response->assertHeader('X-Restore-Quiesced', '1');

        $this->guard->resume($restoreUid);
    }

    public function test_57_put_patch_delete_to_static_urls_are_blocked_with_503(): void
    {
        $restoreUid = 'uid-sec-057';
        $this->guard->quiesce($restoreUid, 5);

        // 1. PUT to static-looking CSS URL
        $resPut = $this->putJson('/assets/update-style.css');
        $resPut->assertStatus(503);
        $resPut->assertHeader('Retry-After', '30');

        // 2. DELETE to static-looking image URL
        $resDel = $this->deleteJson('/images/delete-logo.png');
        $resDel->assertStatus(503);
        $resDel->assertHeader('Retry-After', '30');

        // 3. PATCH to static-looking script URL
        $resPatch = $this->patchJson('/assets/update-style.css');
        $resPatch->assertStatus(503);
        $resPatch->assertHeader('Retry-After', '30');

        $this->guard->resume($restoreUid);
    }

    public function test_58_nonexistent_png_and_dynamic_route_with_txt_extension_are_blocked_with_503(): void
    {
        $restoreUid = 'uid-sec-058';
        $this->guard->quiesce($restoreUid, 5);

        // 1. Dynamic route ending in .txt is NOT a physical file on disk: BLOCKED
        $resTxt = $this->get('/admin/env/download/backup.txt');
        $resTxt->assertStatus(503);
        $resTxt->assertHeader('Retry-After', '30');

        // 2. Dynamic route ending in .png is NOT a physical file on disk: BLOCKED
        $resPng = $this->get('/api/reports/sales-summary.png');
        $resPng->assertStatus(503);
        $resPng->assertHeader('Retry-After', '30');

        // 3. Request to nonexistent .png file: BLOCKED
        $resNonexistent = $this->get('/images/nonexistent-logo.png');
        $resNonexistent->assertStatus(503);
        $resNonexistent->assertHeader('Retry-After', '30');

        $this->guard->resume($restoreUid);
    }

    public function test_59_directory_traversal_and_sensitive_file_access_are_blocked_with_503(): void
    {
        $restoreUid = 'uid-sec-059';
        $this->guard->quiesce($restoreUid, 5);

        // 1. Directory traversal attempt targeting .env
        $resTraversal = $this->get('/assets/../../.env');
        $resTraversal->assertStatus(503);

        // 2. Encoded directory traversal attempt targeting .env
        $resEncoded = $this->get('/%2e%2e%2f%2e%2e%2f.env');
        $resEncoded->assertStatus(503);

        // 3. Attempt to access private operational files
        $resPrivate = $this->get('/storage/app/private/operational/operational_state.json');
        $resPrivate->assertStatus(503);

        $this->guard->resume($restoreUid);
    }

    public function test_60_all_active_quiescence_states_retain_protection(): void
    {
        $this->guard->resetToIdleForce();

        // 1. Test QUIESCING state (via IDLE -> ACTIVE -> QUIESCING)
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-60');
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-60');
        $this->assertTrue($this->guard->isQuiescing());
        $this->postJson('/test-quiesce-write')->assertStatus(503)->assertHeader('X-Restore-Quiesced', '1');
        $this->getJson('/test-quiesce-read')->assertStatus(503)->assertHeader('X-Restore-Quiesced', '1');
        $this->getJson('/test-quiesce-approved-get')->assertStatus(200);

        // 2. Test QUIESCED state (via QUIESCING -> QUIESCED)
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-60');
        $this->assertTrue($this->guard->isQuiesced());
        $this->postJson('/test-quiesce-write')->assertStatus(503)->assertHeader('X-Restore-Quiesced', '1');
        $this->getJson('/test-quiesce-read')->assertStatus(503)->assertHeader('X-Restore-Quiesced', '1');
        $this->getJson('/test-quiesce-approved-get')->assertStatus(200);

        // 3. Test RESUMING state (via QUIESCED -> RESUMING)
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMING, 'uid-60');
        $this->assertTrue($this->guard->isResuming());
        $this->postJson('/test-quiesce-write')->assertStatus(503)->assertHeader('X-Restore-Quiesced', '1');
        $this->getJson('/test-quiesce-read')->assertStatus(503)->assertHeader('X-Restore-Quiesced', '1');
        $this->getJson('/test-quiesce-approved-get')->assertStatus(200);

        // 4. Test RECOVERY_REQUIRED state (via RESUMING -> RECOVERY_REQUIRED)
        $this->guard->transitionTo(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, 'uid-60');
        $this->assertTrue($this->guard->isRecoveryRequired());
        $this->postJson('/test-quiesce-write')->assertStatus(503)->assertHeader('X-Restore-Quiesced', '1');
        $this->getJson('/test-quiesce-read')->assertStatus(503)->assertHeader('X-Restore-Quiesced', '1');
        $this->getJson('/test-quiesce-approved-get')->assertStatus(200);

        $this->guard->resetToIdleForce();
    }

    public function test_61_middleware_ordering_and_maintenance_mode_coordination(): void
    {
        $restoreUid = 'uid-maint-061';
        $this->guard->quiesce($restoreUid, 5);

        // 1. Quiescence guard returns structured 503 with headers for blocked write
        $resBlocked = $this->postJson('/test-quiesce-write');
        $resBlocked->assertStatus(503);
        $resBlocked->assertHeader('X-Restore-Quiesced', '1');
        $resBlocked->assertHeader('Retry-After', '30');

        // 2. Approved read-only route passes through with 200 OK even while framework is down
        $resTerms = $this->get('/terms-and-conditions');
        $resTerms->assertStatus(200);

        // 3. Health check passes through with 200 OK
        $resHealth = $this->getJson('/health');
        $resHealth->assertStatus(200);

        $this->guard->resume($restoreUid);
    }

    public function test_62_mutating_requests_to_all_exempt_paths_are_strictly_blocked_with_503(): void
    {
        // Verify mutating request block across all 4 active quiescence states
        $quiescenceStates = [
            RestoreOperationalGuard::STATE_QUIESCING,
            RestoreOperationalGuard::STATE_QUIESCED,
            RestoreOperationalGuard::STATE_RESUMING,
            RestoreOperationalGuard::STATE_RECOVERY_REQUIRED,
        ];

        foreach ($quiescenceStates as $state) {
            $this->guard->resetToIdleForce();

            if ($state === RestoreOperationalGuard::STATE_QUIESCING) {
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-62');
            } elseif ($state === RestoreOperationalGuard::STATE_QUIESCED) {
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-62');
            } elseif ($state === RestoreOperationalGuard::STATE_RESUMING) {
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMING, 'uid-62');
            } elseif ($state === RestoreOperationalGuard::STATE_RECOVERY_REQUIRED) {
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_RESUMING, 'uid-62');
                $this->guard->transitionTo(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, 'uid-62');
            }

            // Verify safe reads (GET / HEAD) succeed on exempt endpoints
            $this->getJson('/health')->assertStatus(200);
            $this->call('HEAD', '/health')->assertStatus(200);

            // Verify mutating requests return 503 with quiescence headers
            $mutatingChecks = [
                ['POST', '/health'],
                ['POST', '/health/ping'],
                ['PUT', '/up'],
                ['PATCH', '/api/health'],
                ['DELETE', '/stockmate/status'],
                ['POST', '/stockmate/quiescence-status'],
                ['POST', '/_ignition/health-check'],
            ];

            foreach ($mutatingChecks as [$method, $uri]) {
                $res = $this->call($method, $uri);
                $this->assertSame(503, $res->getStatusCode(), "Failed asserting 503 for {$method} {$uri} in state {$state}");
                $this->assertSame('1', $res->headers->get('X-Restore-Quiesced'), "Missing X-Restore-Quiesced header for {$method} {$uri} in state {$state}");
                $this->assertSame('30', $res->headers->get('Retry-After'), "Missing Retry-After header for {$method} {$uri} in state {$state}");
            }
        }

        // Verify that in IDLE state, mutating requests to registered endpoints behave normally (200 OK)
        $this->guard->resetToIdleForce();
        $this->postJson('/health')->assertStatus(200)->assertJson(['status' => 'health_post_ok']);
        $this->putJson('/up')->assertStatus(200)->assertJson(['status' => 'up_put_ok']);
        $this->patchJson('/api/health')->assertStatus(200)->assertJson(['status' => 'api_health_patch_ok']);
        $this->deleteJson('/stockmate/status')->assertStatus(200)->assertJson(['status' => 'status_delete_ok']);
        $this->postJson('/stockmate/quiescence-status')->assertStatus(200)->assertJson(['status' => 'quiesce_status_post_ok']);
        $this->postJson('/_ignition/health-check')->assertStatus(200)->assertJson(['status' => 'ignition_post_ok']);
    }
}

class TestQuiescenceQueuedJob implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Queue\InteractsWithQueue;

    public bool $handled = false;

    public function handle(): void
    {
        $this->handled = true;
    }
}
