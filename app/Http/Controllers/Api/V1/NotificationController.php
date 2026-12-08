<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Authenticated real-time notifications endpoint powering Web Workspace live popups,
 * Notification Bell drawer, Android foreground popups, and background push sync.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $afterId = max(0, (int) $request->query('after_id', 0));
        $unreadOnly = filter_var($request->query('unread_only', false), FILTER_VALIDATE_BOOLEAN);
        $limit = max(1, min(50, (int) $request->query('limit', 25)));

        $query = UserNotification::query()
            ->where('user_id', $user->id)
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('id')
            ->limit($limit);

        $items = $query->get();

        $unreadCount = UserNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        $latestId = (int) (UserNotification::query()
            ->where('user_id', $user->id)
            ->max('id') ?? 0);

        return response()->json([
            'unread_count' => $unreadCount,
            'latest_id' => $latestId,
            'data' => $items->map(static fn (UserNotification $n): array => $n->toApiArray())->values()->all(),
        ]);
    }

    public function markRead(Request $request, UserNotification $notification): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($notification->user_id !== $user->id) {
            return response()->json(['message' => 'Notification not found.'], 404);
        }

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        $unreadCount = UserNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'message' => 'Notification marked as read.',
            'unread_count' => $unreadCount,
            'notification' => $notification->toApiArray(),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        UserNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => 'All notifications marked as read.',
            'unread_count' => 0,
        ]);
    }
}
