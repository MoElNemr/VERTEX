<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * List paginated in-app notifications for the authenticated User or TeamMember.
     */
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $perPage = min(50, max(5, (int) $request->query('per_page', 20)));

        $notifications = AppNotification::where('notifiable_type', $actor->getMorphClass())
            ->where('notifiable_id', $actor->getKey())
            ->orderByDesc('id')
            ->paginate($perPage);

        $unreadCount = AppNotification::where('notifiable_type', $actor->getMorphClass())
            ->where('notifiable_id', $actor->getKey())
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => [
                'notifications' => $notifications,
                'unread_count' => $unreadCount,
                'preferences' => $actor->resolvedNotificationPreferences(),
            ],
        ]);
    }

    /**
     * Register or refresh an FCM device token for the authenticated actor.
     */
    public function registerDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'in:'.implode(',', DeviceToken::PLATFORMS)],
            'device_name' => ['nullable', 'string', 'max:190'],
        ]);

        $actor = $request->user();
        $preferences = $actor->resolvedNotificationPreferences();

        $device = DeviceToken::updateOrCreate(
            ['token' => trim((string) $validated['token'])],
            [
                'tokenable_type' => $actor->getMorphClass(),
                'tokenable_id' => $actor->getKey(),
                'platform' => $validated['platform'] ?? 'android',
                'device_name' => isset($validated['device_name']) ? trim((string) $validated['device_name']) : null,
                'preferences' => $preferences,
                'last_used_at' => now(),
            ]
        );

        return response()->json([
            'data' => ['device' => $device],
            'message' => 'تم تسجيل الجهاز لتلقي الإشعارات بنجاح.',
        ]);
    }

    /**
     * Unregister an FCM device token on logout.
     */
    public function unregisterDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        $actor = $request->user();

        DeviceToken::where('token', trim((string) $validated['token']))
            ->where('tokenable_type', $actor->getMorphClass())
            ->where('tokenable_id', $actor->getKey())
            ->delete();

        return response()->json([
            'data' => ['removed' => true],
            'message' => 'تم إلغاء تسجيل الجهاز بنجاح.',
        ]);
    }

    /**
     * Update per-channel notification mute flags for the actor and their registered devices.
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'messages' => ['nullable', 'boolean'],
            'escalations' => ['nullable', 'boolean'],
            'orders' => ['nullable', 'boolean'],
            'billing' => ['nullable', 'boolean'],
            'broadcasts' => ['nullable', 'boolean'],
            'token' => ['nullable', 'string', 'max:512'],
        ]);

        $actor = $request->user();
        $current = $actor->resolvedNotificationPreferences();

        foreach (array_keys(DeviceToken::DEFAULT_PREFERENCES) as $channel) {
            if (array_key_exists($channel, $validated) && $validated[$channel] !== null) {
                $current[$channel] = (bool) $validated[$channel];
            }
        }

        $actor->update(['notification_preferences' => $current]);

        $deviceQuery = DeviceToken::where('tokenable_type', $actor->getMorphClass())
            ->where('tokenable_id', $actor->getKey());

        if (! empty($validated['token'])) {
            $deviceQuery->where('token', trim((string) $validated['token']));
        }

        $deviceQuery->update(['preferences' => json_encode($current)]);

        return response()->json([
            'data' => ['preferences' => $current],
            'message' => 'تم تحديث تفضيلات الإشعارات بنجاح.',
        ]);
    }

    /**
     * Mark a single notification as read (strictly scoped to authenticated actor).
     */
    public function markRead(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();

        $notification = AppNotification::where('id', $id)
            ->where('notifiable_type', $actor->getMorphClass())
            ->where('notifiable_id', $actor->getKey())
            ->first();

        if (! $notification) {
            return response()->json([
                'message' => 'الإشعار غير موجود.',
            ], 404);
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        $unreadCount = AppNotification::where('notifiable_type', $actor->getMorphClass())
            ->where('notifiable_id', $actor->getKey())
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => [
                'notification' => $notification->fresh(),
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    /**
     * Mark all unread notifications for the authenticated actor as read.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $actor = $request->user();

        AppNotification::where('notifiable_type', $actor->getMorphClass())
            ->where('notifiable_id', $actor->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'data' => ['unread_count' => 0],
            'message' => 'تم تحديد جميع الإشعارات كمقروءة.',
        ]);
    }
}
