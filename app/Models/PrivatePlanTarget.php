<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivatePlanTarget extends Model
{
    use HasFactory;

    protected $table = 'private_plan_targets';

    protected $fillable = [
        'offer_id',
        'user_id',
        'tenant_id',
        'redeemed_at',
        'status',
        'notes',
    ];

    protected $casts = [
        'offer_id' => 'integer',
        'user_id' => 'integer',
        'redeemed_at' => 'datetime',
    ];

    const STATUS_AVAILABLE = 'available';
    const STATUS_REDEEMED = 'redeemed';
    const STATUS_REVOKED = 'revoked';
    const STATUS_EXPIRED = 'expired';

    public function offer(): BelongsTo
    {
        return $this->belongsTo(PrivatePlanOffer::class, 'offer_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
