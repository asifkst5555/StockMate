<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierLedgerExclusion extends Model
{
    protected $table = 'supplier_ledger_exclusions';

    protected $fillable = [
        'record_table',
        'record_id',
        'exclusion_group',
        'reference_code',
        'reason',
    ];
}
