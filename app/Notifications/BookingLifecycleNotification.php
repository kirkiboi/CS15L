<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class BookingLifecycleNotification extends Notification
{
    public const TYPE_REQUESTED = 'booking_requested';

    public const TYPE_ACCEPTED = 'booking_accepted';

    public const TYPE_DECLINED = 'booking_declined';

    public const TYPE_RENTER_CANCELLED = 'booking_renter_cancelled';

    public const TYPE_EXPIRED = 'booking_expired';

    public const TYPE_OWNER_CANCELLED = 'booking_owner_cancelled';

    /**
     * @var list<string>
     */
    public const TYPES = [
        self::TYPE_REQUESTED,
        self::TYPE_ACCEPTED,
        self::TYPE_DECLINED,
        self::TYPE_RENTER_CANCELLED,
        self::TYPE_EXPIRED,
        self::TYPE_OWNER_CANCELLED,
    ];

    public function __construct(
        private readonly string $eventType,
        private readonly string $title,
        private readonly string $message,
        private readonly string $listingTitle,
        private readonly int $bookingId,
        private readonly string $audience,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => $this->eventType,
            'title' => $this->title,
            'message' => $this->message,
            'listing_title' => $this->listingTitle,
            'booking_id' => $this->bookingId,
            'booking_reference' => "Booking #{$this->bookingId}",
            'booking_audience' => $this->audience,
            'url' => route(
                $this->audience === 'owner' ? 'bookings.incoming' : 'bookings.index',
                [],
                false,
            ),
        ];
    }
}
