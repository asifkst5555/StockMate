<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Non-destructively register the 53 verified Phase 3.2.4-3.2.9 local QA/test historical
     * records in supplier_ledger_exclusions when running against that exact dataset.
     * Zero mutations are ever performed on purchases, purchases_return, suppliers, or stock tables.
     */
    public function up(): void
    {
        if (! Schema::hasTable('supplier_ledger_exclusions')
            || ! Schema::hasTable('purchases')
            || ! Schema::hasTable('purchases_return')) {
            return;
        }

        $now = now();

        // Group A (31): #115 (QA workflow test) and #174-#203 (NorthStarUsaThreeStoreSeeder)
        $groupA = DB::table('purchases')
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->where('id', 115)
                        ->where('reference_code', 'PU_111115')
                        ->where('notes', 'QA Controlled Purchase +50');
                })->orWhere(function ($sub) {
                    $sub->whereBetween('id', [174, 203])
                        ->where('reference_code', 'like', 'PO_111%')
                        ->where('notes', 'like', 'Weekly wholesale restock%')
                        ->whereNull('payment_status');
                });
            })
            ->get(['id', 'reference_code']);

        foreach ($groupA as $row) {
            $this->registerExclusion(
                'purchases',
                (int) $row->id,
                'group_a_qa',
                $row->reference_code,
                'Phase 3.2.9 Group A: QA/seed purchase preserved for inventory; excluded from historical payment backfill.',
                $now
            );
        }

        // Group B (12): #77, #80, #83, #86, #89, #92, #95, #98, #101, #104, #107, #110
        $groupBIds = [77, 80, 83, 86, 89, 92, 95, 98, 101, 104, 107, 110];
        $groupB = DB::table('purchases')
            ->whereIn('id', $groupBIds)
            ->where('notes', 'like', 'FreshMart Demo Restock Order%')
            ->whereNull('partial_amount')
            ->get(['id', 'reference_code', 'status']);

        foreach ($groupB as $row) {
            $isOrdered = ((int) $row->status === 3);
            $this->registerExclusion(
                'purchases',
                (int) $row->id,
                $isOrdered ? 'group_b_ordered_deposit' : 'group_b_qa',
                $row->reference_code,
                $isOrdered
                    ? 'Phase 3.2.9 Group B: FreshMartDemoSeeder ORDERED deposit preserved; excluded from received inventory & ledger payment backfill.'
                    : 'Phase 3.2.9 Group B: FreshMartDemoSeeder PARTIAL purchase preserved for inventory; excluded from historical payment backfill.',
                $now
            );
        }

        // Group C (2): #166 (PR_111166 QA-SEED-PR-01) and #171 (PR_111171 QA-STRESS-094244-PR1)
        $groupC = DB::table('purchases_return')
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->where('id', 166)
                        ->where('reference_code', 'PR_111166')
                        ->where('notes', 'QA-SEED-PR-01');
                })->orWhere(function ($sub) {
                    $sub->where('id', 171)
                        ->where('reference_code', 'PR_111171')
                        ->where('notes', 'QA-STRESS-094244-PR1');
                });
            })
            ->get(['id', 'reference_code']);

        foreach ($groupC as $row) {
            $this->registerExclusion(
                'purchases_return',
                (int) $row->id,
                'group_c_qa_return',
                $row->reference_code,
                'Phase 3.2.9 Group C: QA/stress purchase return preserved with FIFO history; excluded from historical cash refund backfill.',
                $now
            );
        }

        // Group D (8): #332, #361, #410, #446, #478, #514, #550, #598
        $groupDIds = [332, 361, 410, 446, 478, 514, 550, 598];
        $groupD = DB::table('purchases as p')
            ->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->whereIn('p.id', $groupDIds)
            ->whereNull('p.tenant_id')
            ->where('s.name', 'like', 'C2B5Sup_A_%')
            ->get(['p.id', 'p.reference_code']);

        foreach ($groupD as $row) {
            $this->registerExclusion(
                'purchases',
                (int) $row->id,
                'group_d_quarantine',
                $row->reference_code,
                'Phase 3.2.9 Group D: Quarantined NULL-tenant PHPUnit artifact preserved untouched and blocked from ledger & financial reports.',
                $now
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('supplier_ledger_exclusions')) {
            return;
        }

        DB::table('supplier_ledger_exclusions')
            ->whereIn('exclusion_group', [
                'group_a_qa',
                'group_b_qa',
                'group_b_ordered_deposit',
                'group_c_qa_return',
                'group_d_quarantine',
            ])
            ->delete();
    }

    private function registerExclusion(
        string $table,
        int $recordId,
        string $group,
        ?string $referenceCode,
        string $reason,
        $timestamp
    ): void {
        $exists = DB::table('supplier_ledger_exclusions')
            ->where('record_table', $table)
            ->where('record_id', $recordId)
            ->exists();

        if (! $exists) {
            DB::table('supplier_ledger_exclusions')->insert([
                'record_table' => $table,
                'record_id' => $recordId,
                'exclusion_group' => $group,
                'reference_code' => $referenceCode,
                'reason' => $reason,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }
};
