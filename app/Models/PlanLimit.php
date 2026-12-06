<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanLimit extends Model
{
    use HasFactory;

    protected $table = 'plan_limits';

    protected $fillable = [
        'plan_id',
        'max_stores',
        'max_products',
        'max_customers',
        'max_suppliers',
        'max_monthly_sales',
        'max_users',
        'max_warehouses',
    ];

    protected $casts = [
        'plan_id' => 'integer',
        'max_stores' => 'integer',
        'max_products' => 'integer',
        'max_customers' => 'integer',
        'max_suppliers' => 'integer',
        'max_monthly_sales' => 'integer',
        'max_users' => 'integer',
        'max_warehouses' => 'integer',
    ];

    const UNLIMITED = -1;

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }
}
