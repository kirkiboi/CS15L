<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $notifications = $user->notifications()
            ->latest()
            ->paginate(20)
            ->through(fn (DatabaseNotification $notification) => $this->present($notification));

        return Inertia::render('notifications/index', [
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $record = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $conversationId = filter_var($record->data['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        abort_unless(($record->data['type'] ?? null) === 'message' && $conversationId !== false, 404);

        $record->markAsRead();

        return to_route('messages.show', $conversationId);
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $now = now();

        $request->user()->unreadNotifications()->update([
            'read_at' => $now,
            'updated_at' => $now,
        ]);

        return back();
    }

    private function present(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'title' => $data['title'] ?? 'Notification',
            'message' => $data['message'] ?? '',
            'url' => $data['url'] ?? route('notifications.index', [], false),
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at?->toISOString(),
        ];
    }
}
