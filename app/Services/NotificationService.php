<?php

namespace App\Services;

use App\Mail\SystemNotificationMail;
use App\Models\NotificationPreference;
use App\Models\Product;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class NotificationService
{
    /** @var array<string, bool> */
    private array $schemaCache = [];

    private function hasTable(string $table): bool
    {
        $requestId = app()->bound('request') ? (string) spl_object_id(request()) : 'cli';
        $conn = (string) config('database.default', 'default');
        $key = $requestId . ':' . $conn . ':t:' . $table;
        if (array_key_exists($key, $this->schemaCache)) {
            return $this->schemaCache[$key];
        }
        if (count($this->schemaCache) > 64) {
            $this->schemaCache = [];
        }

        return $this->schemaCache[$key] = Schema::hasTable($table);
    }

    private function hasColumn(string $table, string $column): bool
    {
        $requestId = app()->bound('request') ? (string) spl_object_id(request()) : 'cli';
        $conn = (string) config('database.default', 'default');
        $key = $requestId . ':' . $conn . ':c:' . $table . '.' . $column;
        if (array_key_exists($key, $this->schemaCache)) {
            return $this->schemaCache[$key];
        }
        if (count($this->schemaCache) > 64) {
            $this->schemaCache = [];
        }

        return $this->schemaCache[$key] = Schema::hasColumn($table, $column);
    }

    /**
     * Dispatch a notification after the current DB transaction commits (or immediately if none).
     */
    public function notify(array $payload): void
    {
        $dispatch = function () use ($payload) {
            try {
                $this->createAndDeliver($payload);
            } catch (\Throwable $e) {
                Log::warning('NotificationService dispatch failed: ' . $e->getMessage(), [
                    'event_type' => $payload['event_type'] ?? null,
                    'tenant_id' => $payload['tenant_id'] ?? null,
                ]);
            }
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($dispatch);
        } else {
            $dispatch();
        }
    }

    /**
     * Persist in-app notifications for authorized recipients and queue optional email delivery.
     *
     * @return Collection<int, SystemNotification>
     */
    public function createAndDeliver(array $payload): Collection
    {
        if (! $this->hasTable('system_notifications')) {
            return collect();
        }

        $tenantId = $payload['tenant_id'] ?? auth()->user()?->tenant_id;
        $storeId = isset($payload['store_id']) ? (int) $payload['store_id'] : null;
        $category = $payload['category'] ?? SystemNotification::CATEGORY_SYSTEM;
        $eventType = $payload['event_type'] ?? ($payload['type'] ?? 'system_event');
        $type = $payload['type'] ?? $eventType;
        $priority = $payload['priority'] ?? SystemNotification::PRIORITY_NORMAL;
        $title = (string) ($payload['title'] ?? 'Notification');
        $message = (string) ($payload['message'] ?? '');
        $actionUrl = $this->sanitizeActionUrl($payload['action_url'] ?? null);
        $entityType = $payload['entity_type'] ?? null;
        $entityId = isset($payload['entity_id']) ? (int) $payload['entity_id'] : null;
        $dedupeKey = $payload['dedupe_key'] ?? null;
        $dedupeMinutes = (int) ($payload['dedupe_minutes'] ?? 0);
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : null;

        $recipientIds = $payload['recipient_user_ids'] ?? null;
        if ($recipientIds === null) {
            $recipientIds = $this->resolveRecipients(
                $tenantId,
                $storeId,
                $payload['required_permission'] ?? null,
                isset($payload['exclude_user_id']) ? (int) $payload['exclude_user_id'] : null
            );
        }

        $recipientIds = array_values(array_unique(array_filter(array_map('intval', (array) $recipientIds))));
        if (empty($recipientIds)) {
            return collect();
        }

        $hasNewCols = $this->hasColumn('system_notifications', 'category');
        $hasPrefTable = $this->hasTable('notification_preferences');
        $isLocked = (bool) (NotificationPreference::CATEGORIES[$category]['locked'] ?? false);

        $prefsByUser = $hasPrefTable
            ? NotificationPreference::whereIn('user_id', $recipientIds)
                ->where('category', $category)
                ->get()
                ->keyBy('user_id')
            : collect();

        $usersById = User::whereIn('id', $recipientIds)->get(['id', 'email', 'tenant_id', 'status'])->keyBy('id');
        $created = collect();

        foreach ($recipientIds as $userId) {
            $user = $usersById->get($userId);
            if (!$user || (int) $user->status === 0) {
                continue;
            }
            if (!empty($tenantId) && !empty($user->tenant_id) && $user->tenant_id !== $tenantId) {
                continue;
            }

            $pref = $prefsByUser->get($userId);
            $inAppEnabled = $isLocked || !$pref || $pref->in_app_enabled;
            $emailEnabled = $pref && $pref->email_enabled;

            if (!$inAppEnabled && !$emailEnabled) {
                continue;
            }

            if ($dedupeKey && $dedupeMinutes > 0 && $hasNewCols) {
                $recentExists = SystemNotification::where('user_id', $userId)
                    ->where('dedupe_key', $dedupeKey)
                    ->where('created_at', '>=', now()->subMinutes($dedupeMinutes))
                    ->exists();
                if ($recentExists) {
                    continue;
                }
            }

            if ($inAppEnabled) {
                $attrs = [
                    'user_id' => $userId,
                    'subscription_id' => $payload['subscription_id'] ?? null,
                    'type' => substr((string) $type, 0, 64),
                    'title' => substr($title, 0, 255),
                    'message' => $message,
                    'action_url' => $actionUrl,
                    'is_read' => false,
                    'data' => $data,
                ];

                if ($hasNewCols) {
                    $attrs['tenant_id'] = $tenantId;
                    $attrs['store_id'] = $storeId;
                    $attrs['category'] = $category;
                    $attrs['event_type'] = substr((string) $eventType, 0, 64);
                    $attrs['priority'] = $priority;
                    $attrs['entity_type'] = $entityType;
                    $attrs['entity_id'] = $entityId;
                    $attrs['dedupe_key'] = $dedupeKey ? substr((string) $dedupeKey, 0, 128) : null;
                }

                $notif = SystemNotification::create($attrs);
                $created->push($notif);

                if ($emailEnabled && !empty($user->email) && config('mail.default') !== 'log') {
                    try {
                        Mail::to($user->email)->queue(new SystemNotificationMail($notif));
                    } catch (\Throwable $mailErr) {
                        Log::warning('Notification email queue failed: ' . $mailErr->getMessage());
                    }
                }
            }
        }

        return $created;
    }

    /**
     * Resolve authorized user IDs within the target tenant (and optional store) holding the required permission.
     *
     * @return int[]
     */
    public function resolveRecipients(
        ?string $tenantId,
        ?int $storeId = null,
        ?string $requiredPermission = null,
        ?int $excludeUserId = null
    ): array {
        $query = User::query()->where('status', 1);

        if (!empty($tenantId)) {
            $query->where('tenant_id', $tenantId);
        }

        if ($excludeUserId !== null) {
            $query->where('id', '!=', $excludeUserId);
        }

        if ($storeId !== null && $this->hasTable('user_stores')) {
            $assignedIds = DB::table('user_stores')->where('store_id', $storeId)->pluck('user_id')->all();
            if (!empty($assignedIds)) {
                $query->whereIn('id', $assignedIds);
            }
        }

        $users = $query->with(['roles.permissions', 'permissions'])->get();
        $ids = [];
        foreach ($users as $user) {
            if ($requiredPermission === null) {
                $ids[] = (int) $user->id;
                continue;
            }
            if ($user->hasRole(Role::ADMIN) || $user->can($requiredPermission)) {
                $ids[] = (int) $user->id;
            }
        }

        return $ids;
    }

    /**
     * Emit low-stock or out-of-stock notifications only on threshold transitions (anti-spam).
     */
    public function notifyLowStockTransition(Product $product, ?Warehouse $warehouse, float $beforeQty, float $afterQty): void
    {
        $threshold = (float) ($product->stock_alert ?? 0);
        if ($threshold <= 0 && $afterQty > 0) {
            return;
        }

        // Only alert when crossing downward into out-of-stock or low-stock
        if ($afterQty <= 0 && $beforeQty > 0) {
            $this->notify([
                'tenant_id' => $product->tenant_id,
                'category' => SystemNotification::CATEGORY_INVENTORY,
                'event_type' => 'out_of_stock',
                'priority' => SystemNotification::PRIORITY_CRITICAL,
                'title' => 'Out of Stock Alert',
                'message' => sprintf(
                    '%s (%s) is now out of stock%s.',
                    $product->name,
                    $product->code,
                    $warehouse ? ' in ' . $warehouse->name : ''
                ),
                'action_url' => '/user/report/report-product-quantity-alert',
                'entity_type' => 'product',
                'entity_id' => $product->id,
                'required_permission' => 'manage_products',
                'dedupe_key' => sprintf('oos:%d:%d', $product->id, $warehouse?->id ?? 0),
                'dedupe_minutes' => 120,
                'data' => [
                    'product_code' => $product->code,
                    'warehouse' => $warehouse?->name,
                    'quantity' => $afterQty,
                ],
            ]);
            return;
        }

        if ($threshold > 0 && $afterQty > 0 && $afterQty <= $threshold && $beforeQty > $threshold) {
            $this->notify([
                'tenant_id' => $product->tenant_id,
                'category' => SystemNotification::CATEGORY_INVENTORY,
                'event_type' => 'low_stock',
                'priority' => SystemNotification::PRIORITY_HIGH,
                'title' => 'Low Stock Alert',
                'message' => sprintf(
                    '%s (%s) dropped to %s (alert threshold: %s)%s.',
                    $product->name,
                    $product->code,
                    rtrim(rtrim(number_format($afterQty, 2, '.', ''), '0'), '.'),
                    rtrim(rtrim(number_format($threshold, 2, '.', ''), '0'), '.'),
                    $warehouse ? ' in ' . $warehouse->name : ''
                ),
                'action_url' => '/user/report/report-product-quantity-alert',
                'entity_type' => 'product',
                'entity_id' => $product->id,
                'required_permission' => 'manage_products',
                'dedupe_key' => sprintf('low:%d:%d', $product->id, $warehouse?->id ?? 0),
                'dedupe_minutes' => 120,
                'data' => [
                    'product_code' => $product->code,
                    'warehouse' => $warehouse?->name,
                    'quantity' => $afterQty,
                    'threshold' => $threshold,
                ],
            ]);
        }
    }

    public function unreadCount(User $user): int
    {
        if (! $this->hasTable('system_notifications')) {
            return 0;
        }
        return SystemNotification::forUser($user)->where('is_read', false)->count();
    }

    public function pruneOld(int $days = 90): int
    {
        if (! $this->hasTable('system_notifications')) {
            return 0;
        }
        return SystemNotification::where('created_at', '<', now()->subDays($days))->delete();
    }

    private function sanitizeActionUrl(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
        $trimmed = trim($url);
        if (str_starts_with($trimmed, '/user/') || str_starts_with($trimmed, '/admin/')) {
            return substr($trimmed, 0, 255);
        }
        return null;
    }
}
