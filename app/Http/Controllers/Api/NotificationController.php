<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DmsNotification;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    // UI-REDESIGN START: notification center API
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(50, (int) $request->integer('per_page', 20)));
        $items = $this->notifications->paginatedFor($request->user(), $perPage);

        return response()->json([
            'data' => collect($items->items())->map(fn (DmsNotification $notification) => $this->formatNotification($notification))->values(),
            'meta' => [
                'total' => $items->total(),
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'unread_count' => $this->notifications->unreadCount($request->user()),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['count' => $this->notifications->unreadCount($request->user())]);
    }

    public function markRead(DmsNotification $notification, Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Notification marked as read.',
            'data' => $this->formatNotification($this->notifications->markRead($notification, $request->user())),
            'unread_count' => $this->notifications->unreadCount($request->user()),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $count = $this->notifications->markAllRead($request->user());

        return response()->json([
            'message' => "{$count} notification".($count === 1 ? '' : 's').' marked as read.',
            'unread_count' => 0,
        ]);
    }

    private function formatNotification(DmsNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => $notification->title,
            'body' => $notification->body,
            'action_url' => $notification->action_url,
            'data' => $notification->data,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
    // UI-REDESIGN END
}
