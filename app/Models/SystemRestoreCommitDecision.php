<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemRestoreCommitDecision extends Model
{
    protected $table = 'system_restore_commit_decisions';

    protected $fillable = [
        'restore_uid',
        'status',
        'decided_at',
        'metadata',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
        'metadata' => 'array',
    ];
}
