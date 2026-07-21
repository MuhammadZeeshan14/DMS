<?php

namespace App\Http\Controllers;

use App\Models\DmsNotification;
use App\Services\NotificationService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    // UI-REDESIGN START: notification center web actions
    public function index(Request $request)
    {
        $items = $this->notifications->paginatedFor($request->user(), 20);
        $unreadCount = $this->notifications->unreadCount($request->user());
        $sidebarFolders = UserDataScope::rootFolders($request->user())
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('notifications.index', compact('items', 'unreadCount', 'sidebarFolders'));
    }

    public function markRead(DmsNotification $notification, Request $request)
    {
        $this->notifications->markRead($notification, $request->user());

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(Request $request)
    {
        $count = $this->notifications->markAllRead($request->user());

        return back()->with('success', "{$count} notification".($count === 1 ? '' : 's').' marked as read.');
    }
    // UI-REDESIGN END
}
