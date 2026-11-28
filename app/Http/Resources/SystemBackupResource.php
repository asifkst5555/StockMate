<?php

namespace App\Http\Resources;

use App\Models\SystemBackup;

/**
 * Class SystemBackupResource
 */
class SystemBackupResource extends BaseJsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        /** @var SystemBackup $backup */
        $backup = $this->resource;

        return [
            'id' => $backup->id,
            'backup_uid' => $backup->backup_uid,
            'filename' => $backup->filename,
            'file_size' => $backup->file_size,
            'table_counts' => $backup->table_counts,
            'media_counts' => $backup->media_counts,
            'checksum' => $backup->checksum,
            'is_encrypted' => $backup->is_encrypted,
            'status' => $backup->status,
            'error_message' => $backup->error_message,
            'created_at' => $backup->created_at,
            'user' => $backup->user ? [
                'id' => $backup->user->id,
                'name' => trim(($backup->user->first_name ?? '') . ' ' . ($backup->user->last_name ?? '')),
                'email' => $backup->user->email,
            ] : null,
        ];
    }
}
