<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class RecurringExpenseOccurrence extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_GENERATED = 'generated';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PROCESSING,
        self::STATUS_GENERATED,
        self::STATUS_FAILED,
        self::STATUS_SKIPPED,
    ];

    protected $table = 'recurring_expense_occurrences';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'recurring_expense_id',
        'expense_id',
        'occurrence_date',
        'status',
        'attempt_count',
        'amount_snapshot',
        'title_snapshot',
        'correlation_id',
        'scheduled_for_at',
        'last_attempted_at',
        'executed_at',
        'error_message',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'recurring_expense_id' => 'integer',
        'expense_id' => 'integer',
        'occurrence_date' => 'date:Y-m-d',
        'attempt_count' => 'integer',
        'amount_snapshot' => 'decimal:2',
        'scheduled_for_at' => 'datetime',
        'last_attempted_at' => 'datetime',
        'executed_at' => 'datetime',
    ];

    public function recurringExpense(): BelongsTo
    {
        return $this->belongsTo(RecurringExpense::class, 'recurring_expense_id', 'id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id', 'id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id')->withoutGlobalScope('tenant');
    }
}
