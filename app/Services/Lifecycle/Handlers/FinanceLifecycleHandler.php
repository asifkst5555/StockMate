<?php

namespace App\Services\Lifecycle\Handlers;

use App\Models\Expense;
use App\Models\User;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class FinanceLifecycleHandler extends BaseLifecycleHandler
{
    public function entityTypes(): array
    {
        return ['expense'];
    }

    public function resolveRecord(string $entityType, int|string $id, User $actor, bool $lockForUpdate = false): ?Model
    {
        return $this->resolveTenantScopedQuery(Expense::class, $id, $actor, $lockForUpdate)->first();
    }

    public function authorize(string $entityType, Model $record, string $action, User $actor): void
    {
        match ($action) {
            'view' => $this->assertAnyPermission($actor, ['view_expenses', 'manage_expenses']),
            LifecycleAction::REVERSE, LifecycleAction::VOID, LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['reverse_expenses', 'delete_expenses', 'manage_expenses']),
            default => $this->assertAnyPermission($actor, ['edit_expenses', 'manage_expenses']),
        };
    }

    public function execute(string $entityType, Model $record, string $action, User $actor, array $payload = []): LifecycleResult
    {
        /** @var Expense $expense */
        $expense = $record;
        $inspection = $this->inspect('expense', $expense, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if ($action !== LifecycleAction::REVERSE) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for expense.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        if (! ($inspection['can_reverse'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }

        $reason = trim((string) ($payload['reason'] ?? 'Expense reversed'));
        $updates = ['lifecycle_state' => 'reversed'];
        if (Schema::hasColumn('expenses', 'reversed_at')) {
            $updates['reversed_at'] = now();
        }
        if (Schema::hasColumn('expenses', 'reversed_by')) {
            $updates['reversed_by'] = $actor->id;
        }
        if (Schema::hasColumn('expenses', 'lifecycle_reason')) {
            $updates['lifecycle_reason'] = mb_substr($reason, 0, 500);
        }

        $expense->forceFill($updates)->save();

        return LifecycleResult::ok($action, 'Expense reversed while preserving financial audit history.', [
            'record' => $expense->fresh(),
        ]);
    }
}
