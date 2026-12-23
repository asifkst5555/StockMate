<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Explicit lifecycle state helpers and scopes for transactional documents.
 */
trait HasLifecycleState
{
    public static function lifecycleInactiveStates(): array
    {
        return ['draft', 'pending_approval', 'voided', 'reversed'];
    }

    public function scopeLifecycleActive(Builder $query): Builder
    {
        $table = $this->getTable();
        if (! Schema::hasColumn($table, 'lifecycle_state')) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($table) {
            $q->whereNotIn($table . '.lifecycle_state', self::lifecycleInactiveStates())
                ->orWhereNull($table . '.lifecycle_state');
        });
    }

    public function scopeLifecycleReversed(Builder $query): Builder
    {
        $table = $this->getTable();
        if (! Schema::hasColumn($table, 'lifecycle_state')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($table . '.lifecycle_state', 'reversed');
    }

    public function scopeLifecycleVoided(Builder $query): Builder
    {
        $table = $this->getTable();
        if (! Schema::hasColumn($table, 'lifecycle_state')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($table . '.lifecycle_state', 'voided');
    }

    public function getEffectiveLifecycleState(): string
    {
        return (string) ($this->lifecycle_state ?: 'posted');
    }

    public function isLifecyclePosted(): bool
    {
        return $this->getEffectiveLifecycleState() === 'posted';
    }

    public function isLifecycleVoided(): bool
    {
        return $this->getEffectiveLifecycleState() === 'voided';
    }

    public function isLifecycleReversed(): bool
    {
        return $this->getEffectiveLifecycleState() === 'reversed';
    }
}
