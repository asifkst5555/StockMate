<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Explicit opt-in query scopes for archivable master entities.
 *
 * Intentionally avoids global scopes so historical reports, invoices,
 * and detail views never lose references to archived records.
 */
trait Archivable
{
    public function scopeActive(Builder $query): Builder
    {
        $table = $this->getTable();
        $col = $this->getArchiveStatusColumn();

        if (! Schema::hasColumn($table, $col)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($table, $col) {
            $q->where($table . '.' . $col, true)
                ->orWhereNull($table . '.' . $col);
        });
    }

    public function scopeArchived(Builder $query): Builder
    {
        $table = $this->getTable();
        $col = $this->getArchiveStatusColumn();

        if (! Schema::hasColumn($table, $col)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($table . '.' . $col, false);
    }

    public function isArchived(): bool
    {
        $col = $this->getArchiveStatusColumn();
        $val = $this->{$col};

        if ($val === null) {
            return false;
        }

        return ! (bool) $val;
    }

    public function getArchiveStatusColumn(): string
    {
        return property_exists($this, 'archiveStatusColumn')
            ? $this->archiveStatusColumn
            : 'is_active';
    }
}
