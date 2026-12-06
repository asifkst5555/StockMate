<?php

namespace App\Services\Importing;

use App\Models\Expense;
use App\Models\ImportJob;
use App\Models\ImportJobRecord;
use App\Models\ManageStock;
use App\Models\POSRegister;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Reporting\ReportAuthorizationService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ImportLineageService
{
    public const PROTECTED_FINANCIAL_OR_STOCK_ENTITIES = [
        Sale::class,
        SaleItem::class,
        SalesPayment::class,
        SaleReturn::class,
        Purchase::class,
        PurchaseItem::class,
        PurchaseReturn::class,
        StockMovement::class,
        ManageStock::class,
        Expense::class,
        POSRegister::class,
    ];

    public function __construct(private ReportAuthorizationService $authService)
    {
    }

    public function computeSnapshotHash(?array $snapshot): ?string
    {
        if ($snapshot === null) {
            return null;
        }

        $normalized = $this->sortRecursive($snapshot);

        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    public function recordCreated(ImportJob $job, string $entityType, int $entityId, array $afterSnapshot): ImportJobRecord
    {
        return ImportJobRecord::create([
            'import_job_id' => $job->id,
            'tenant_id' => $job->tenant_id,
            'store_id' => $job->store_id,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => ImportJobRecord::ACTION_CREATED,
            'before_snapshot_json' => null,
            'after_snapshot_json' => $afterSnapshot,
            'before_hash' => null,
            'after_hash' => $this->computeSnapshotHash($afterSnapshot),
            'is_rolled_back' => false,
        ]);
    }

    public function recordUpdated(
        ImportJob $job,
        string $entityType,
        int $entityId,
        array $beforeSnapshot,
        array $afterSnapshot
    ): ImportJobRecord {
        return ImportJobRecord::create([
            'import_job_id' => $job->id,
            'tenant_id' => $job->tenant_id,
            'store_id' => $job->store_id,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => ImportJobRecord::ACTION_UPDATED,
            'before_snapshot_json' => $beforeSnapshot,
            'after_snapshot_json' => $afterSnapshot,
            'before_hash' => $this->computeSnapshotHash($beforeSnapshot),
            'after_hash' => $this->computeSnapshotHash($afterSnapshot),
            'is_rolled_back' => false,
        ]);
    }

    /**
     * Roll back an import job safely inside a DB transaction with row locks, dependency checks,
     * and controlled compensating reversals for financial/stock transactions.
     */
    public function rollbackImportJob(
        ImportJob $job,
        User $actor,
        ?callable $dependencyChecker = null,
        ?callable $compensatingReverser = null
    ): array {
        $this->authService->assertUserBelongsToStore($actor, (int) $job->store_id);
        if (! $actor->hasRole(Role::SUPER_ADMIN) && (string) $actor->tenant_id !== (string) $job->tenant_id) {
            throw new UnprocessableEntityHttpException('Cross-tenant import rollback is forbidden.');
        }

        return DB::transaction(function () use ($job, $actor, $dependencyChecker, $compensatingReverser) {
            /** @var ImportJob $lockedJob */
            $lockedJob = ImportJob::withoutGlobalScope('tenant')
                ->whereKey($job->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedJob->status === ImportJob::STATUS_ROLLED_BACK) {
                throw new UnprocessableEntityHttpException('Import job has already been rolled back.');
            }

            $records = ImportJobRecord::withoutGlobalScope('tenant')
                ->where('import_job_id', $lockedJob->id)
                ->where('tenant_id', $lockedJob->tenant_id)
                ->where('store_id', $lockedJob->store_id)
                ->where('is_rolled_back', false)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $reversedCount = 0;
            $compensatedCount = 0;

            foreach ($records as $record) {
                $isProtectedLedger = ImportModuleRegistry::isFinancialOrStockModule($lockedJob->module)
                    || in_array($record->entity_type, self::PROTECTED_FINANCIAL_OR_STOCK_ENTITIES, true);

                if ($isProtectedLedger) {
                    if (! $compensatingReverser) {
                        throw new UnprocessableEntityHttpException(
                            "Direct deletion of {$record->entity_type} #{$record->entity_id} is forbidden; a controlled compensating reversal handler is required."
                        );
                    }

                    $reversalRef = $compensatingReverser($record, $lockedJob, $actor);
                    $record->update([
                        'is_rolled_back' => true,
                        'rolled_back_at' => now(),
                        'reversal_reference' => $reversalRef ?: "COMP_REV_{$lockedJob->id}_{$record->id}",
                    ]);
                    $compensatedCount++;
                    continue;
                }

                if ($dependencyChecker && $dependencyChecker($record)) {
                    throw new UnprocessableEntityHttpException(
                        "Cannot roll back {$record->entity_type} #{$record->entity_id} because downstream transactions depend on it."
                    );
                }

                $modelClass = $record->entity_type;
                if (class_exists($modelClass)) {
                    $entity = $modelClass::withoutGlobalScope('tenant')
                        ->whereKey($record->entity_id)
                        ->lockForUpdate()
                        ->first();

                    if ($entity) {
                        if ($record->action === ImportJobRecord::ACTION_UPDATED) {
                            $currentSnapshot = array_intersect_key(
                                $entity->getAttributes(),
                                $record->after_snapshot_json ?? []
                            );
                            if ($record->after_hash && $this->computeSnapshotHash($currentSnapshot) !== $record->after_hash) {
                                throw new UnprocessableEntityHttpException(
                                    "Cannot roll back {$record->entity_type} #{$record->entity_id} because it was modified after the import."
                                );
                            }
                            if (! empty($record->before_snapshot_json)) {
                                $entity->forceFill($record->before_snapshot_json)->save();
                            }
                        } elseif ($record->action === ImportJobRecord::ACTION_CREATED) {
                            $entity->delete();
                        }
                    }
                }

                $record->update([
                    'is_rolled_back' => true,
                    'rolled_back_at' => now(),
                ]);
                $reversedCount++;
            }

            $lockedJob->update([
                'status' => ImportJob::STATUS_ROLLED_BACK,
                'rolled_back_at' => now(),
                'rolled_back_by' => $actor->id,
            ]);

            return [
                'import_job_id' => $lockedJob->id,
                'reversed_records' => $reversedCount,
                'compensated_records' => $compensatedCount,
                'status' => ImportJob::STATUS_ROLLED_BACK,
            ];
        });
    }

    private function sortRecursive(array $data): array
    {
        ksort($data);
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursive($value);
            }
        }

        return $data;
    }
}
