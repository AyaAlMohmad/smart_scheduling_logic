<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Services\StudyReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        app(StudyReminderService::class)->generate($request->user());
        $notifications = $request->user()->appNotifications()->latest('id')->paginate(20);
        if ($request->expectsJson()) {
            return response()->json([
                'data' => $notifications->getCollection()->map->plannerData(),
                'nextPageUrl' => $notifications->nextPageUrl(),
                'unreadCount' => $request->user()->appNotifications()->unread()->count(),
            ]);
        }

        return view('notifications.index', compact('notifications'));
    }

    public function markRead(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);

        $notification->update(['is_read' => true]);

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->appNotifications()->unread()->update(['is_read' => true]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function destroy(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);

        $notification->delete();

        return back();
    }
}
