<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Conversation;
use App\Notifications\BookingLifecycleNotification;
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
        $data = $record->data;
        $type = $data['type'] ?? null;

        if ($type === 'message') {
            $conversationId = filter_var($data['conversation_id'] ?? null, FILTER_VALIDATE_INT);
            abort_unless($conversationId !== false, 404);

            Conversation::query()
                ->whereKey($conversationId)
                ->where(function ($query) use ($request) {
                    $query->where('owner_id', $request->user()->id)
                        ->orWhere('renter_id', $request->user()->id);
                })
                ->firstOrFail();

            $destination = route('messages.show', $conversationId, false);

            abort_unless(($data['url'] ?? null) === $destination, 404);
            $routeName = 'messages.show';
            $routeParameters = [$conversationId];
        } elseif (in_array($type, BookingLifecycleNotification::TYPES, true)) {
            $bookingId = filter_var($data['booking_id'] ?? null, FILTER_VALIDATE_INT);
            $audience = $data['booking_audience'] ?? null;
            $expectedAudiences = [
                BookingLifecycleNotification::TYPE_REQUESTED => ['owner'],
                BookingLifecycleNotification::TYPE_ACCEPTED => ['renter'],
                BookingLifecycleNotification::TYPE_DECLINED => ['renter'],
                BookingLifecycleNotification::TYPE_RENTER_CANCELLED => ['owner'],
                BookingLifecycleNotification::TYPE_EXPIRED => ['owner', 'renter'],
                BookingLifecycleNotification::TYPE_OWNER_CANCELLED => ['renter'],
            ];

            abort_unless(
                $bookingId !== false
                && in_array($audience, $expectedAudiences[$type], true),
                404
            );

            $bookingColumn = $audience === 'owner' ? 'owner_id' : 'renter_id';
            Booking::query()
                ->whereKey($bookingId)
                ->where($bookingColumn, $request->user()->id)
                ->firstOrFail();

            $routeName = $audience === 'owner' ? 'bookings.incoming' : 'bookings.index';
            $destination = route($routeName, [], false);

            abort_unless(($data['url'] ?? null) === $destination, 404);
            $routeParameters = [];
        } else {
            abort(404);
        }

        $record->markAsRead();

        return to_route($routeName, $routeParameters);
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

    /**
     * @return array<string, mixed>
     */
    private function present(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'type' => $data['type'] ?? 'notification',
            'title' => $data['title'] ?? 'Notification',
            'message' => $data['message'] ?? '',
            'url' => $data['url'] ?? route('notifications.index', [], false),
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at?->toISOString(),
        ];
    }
}
