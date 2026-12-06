<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\NotificationPreference;
use App\Models\SystemNotification;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class NotificationAPIController extends AppBaseController
{
    public function __construct(private NotificationService $notificationService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!Schema::hasTable('system_notifications')) {
            return $this->sendResponse([
                'items' => [],
                'unread_count' => 0,
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0],
            ], 'Notifications retrieved successfully');
        }

        $perPage = max(1, min(50, (int) $request->integer('per_page', 15)));
        $status = (string) $request->query('status', 'all');
        $category = (string) $request->query('category', '');
        $search = trim((string) $request->query('search', ''));

        $query = SystemNotification::forUser($user)->orderByDesc('created_at')->orderByDesc('id');

        if ($status === 'unread') {
            $query->where('is_read', false);
        } elseif ($status === 'read') {
            $query->where('is_read', true);
        }

        if ($category !== '' && $category !== 'all' && Schema::hasColumn('system_notifications', 'category')) {
            $query->where('category', $category);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%' . $search . '%')
                  ->orWhere('message', 'like', '%' . $search . '%');
            });
        }

        $paginator = $query->paginate($perPage);

        return $this->sendResponse([
            'items' => $paginator->items(),
            'unread_count' => $this->notificationService->unreadCount($user),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ], 'Notifications retrieved successfully');
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return $this->sendResponse([
            'unread_count' => $this->notificationService->unreadCount($request->user()),
        ], 'Unread count retrieved successfully');
    }

    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $notification = SystemNotification::forUser($request->user())->where('id', $id)->first();
        if (!$notification) {
            return $this->sendError('Notification not found.', 404);
        }

        $notification->markAsRead();

        return $this->sendResponse([
            'notification' => $notification->fresh(),
            'unread_count' => $this->notificationService->unreadCount($request->user()),
        ], 'Notification marked as read');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        SystemNotification::forUser($user)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return $this->sendResponse([
            'unread_count' => 0,
        ], 'All notifications marked as read');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $notification = SystemNotification::forUser($request->user())->where('id', $id)->first();
        if (!$notification) {
            return $this->sendError('Notification not found.', 404);
        }

        $notification->delete();

        return $this->sendResponse([
            'unread_count' => $this->notificationService->unreadCount($request->user()),
        ], 'Notification deleted');
    }

    public function clearAll(Request $request): JsonResponse
    {
        $user = $request->user();
        SystemNotification::forUser($user)->delete();

        return $this->sendResponse([
            'unread_count' => 0,
        ], 'All notifications cleared');
    }

    public function getPreferences(Request $request): JsonResponse
    {
        $user = $request->user();
        $saved = Schema::hasTable('notification_preferences')
            ? NotificationPreference::where('user_id', $user->id)->get()->keyBy('category')
            : collect();

        $categories = [];
        foreach (NotificationPreference::CATEGORIES as $key => $meta) {
            $pref = $saved->get($key);
            $locked = (bool) ($meta['locked'] ?? false);
            $categories[] = [
                'category' => $key,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'locked' => $locked,
                'in_app_enabled' => $locked ? true : ($pref ? (bool) $pref->in_app_enabled : true),
                'email_enabled' => $pref ? (bool) $pref->email_enabled : false,
                'push_enabled' => $pref ? (bool) $pref->push_enabled : false,
                'digest_frequency' => $pref ? $pref->digest_frequency : 'instant',
            ];
        }

        return $this->sendResponse([
            'preferences' => $categories,
        ], 'Notification preferences retrieved successfully');
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'preferences' => 'required|array',
            'preferences.*.category' => 'required|string|max:32',
            'preferences.*.in_app_enabled' => 'required|boolean',
            'preferences.*.email_enabled' => 'required|boolean',
            'preferences.*.push_enabled' => 'required|boolean',
            'preferences.*.digest_frequency' => 'nullable|in:instant,daily,weekly',
        ]);

        $user = $request->user();
        $allowedKeys = array_keys(NotificationPreference::CATEGORIES);

        foreach ($validated['preferences'] as $item) {
            $cat = $item['category'];
            if (!in_array($cat, $allowedKeys, true)) {
                continue;
            }
            $locked = (bool) (NotificationPreference::CATEGORIES[$cat]['locked'] ?? false);

            NotificationPreference::updateOrCreate(
                ['user_id' => $user->id, 'category' => $cat],
                [
                    'tenant_id' => $user->tenant_id,
                    'in_app_enabled' => $locked ? true : (bool) $item['in_app_enabled'],
                    'email_enabled' => (bool) $item['email_enabled'],
                    'push_enabled' => (bool) $item['push_enabled'],
                    'digest_frequency' => $item['digest_frequency'] ?? 'instant',
                ]
            );
        }

        return $this->getPreferences($request);
    }
}
