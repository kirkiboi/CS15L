<?php

namespace App\Models;

use App\Notifications\BookingLifecycleNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $listing_id
 * @property int $owner_id
 * @property int $renter_id
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 * @property string $daily_rate
 * @property string $total_price
 * @property string $status
 * @property string $payment_status
 * @property CarbonImmutable|null $payment_deadline_at
 * @property CarbonImmutable|null $renter_handover_confirmed_at
 * @property CarbonImmutable|null $owner_handover_confirmed_at
 * @property CarbonImmutable|null $returned_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'listing_id',
    'owner_id',
    'renter_id',
    'start_date',
    'end_date',
    'daily_rate',
    'total_price',
    'status',
    'payment_status',
    'payment_deadline_at',
    'renter_handover_confirmed_at',
    'owner_handover_confirmed_at',
    'returned_at',
])]
class Booking extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_ONGOING = 'ongoing';

    public const STATUS_COMPLETED = 'completed';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACCEPTED,
        self::STATUS_DECLINED,
        self::STATUS_CANCELLED,
        self::STATUS_EXPIRED,
        self::STATUS_ONGOING,
        self::STATUS_COMPLETED,
    ];

    public const PAYMENT_STATUS_UNPAID = 'unpaid';

    public const PAYMENT_STATUS_PENDING = 'pending';

    public const PAYMENT_STATUS_PAID = 'paid';

    public const PAYMENT_STATUS_HELD = 'held';

    public const PAYMENT_STATUS_RELEASE_PENDING = 'release_pending';

    public const PAYMENT_STATUS_RELEASED = 'released';

    public const PAYMENT_STATUS_FAILED = 'failed';

    public const PAYMENT_STATUS_REFUNDED = 'refunded';

    /**
     * @var list<string>
     */
    public const PAYMENT_STATUSES = [
        self::PAYMENT_STATUS_UNPAID,
        self::PAYMENT_STATUS_PENDING,
        self::PAYMENT_STATUS_PAID,
        self::PAYMENT_STATUS_HELD,
        self::PAYMENT_STATUS_RELEASE_PENDING,
        self::PAYMENT_STATUS_RELEASED,
        self::PAYMENT_STATUS_FAILED,
        self::PAYMENT_STATUS_REFUNDED,
    ];

    /**
     * @var list<string>
     */
    public const UNPAID_PAYMENT_STATUSES = [
        self::PAYMENT_STATUS_UNPAID,
        self::PAYMENT_STATUS_PENDING,
        self::PAYMENT_STATUS_FAILED,
    ];

    /**
     * @var list<string>
     */
    public const CONFIRMED_PAYMENT_STATUSES = [
        self::PAYMENT_STATUS_PAID,
        self::PAYMENT_STATUS_HELD,
        self::PAYMENT_STATUS_RELEASE_PENDING,
        self::PAYMENT_STATUS_RELEASED,
    ];

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'payment_status' => self::PAYMENT_STATUS_UNPAID,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'daily_rate' => 'decimal:2',
            'total_price' => 'decimal:2',
            'payment_deadline_at' => 'datetime',
            'renter_handover_confirmed_at' => 'datetime',
            'owner_handover_confirmed_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function renter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'renter_id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasOne<Payment, $this> */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function isDeclined(): bool
    {
        return $this->status === self::STATUS_DECLINED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    public function isOngoing(): bool
    {
        return $this->status === self::STATUS_ONGOING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isPaymentUnpaid(): bool
    {
        return in_array($this->payment_status, self::UNPAID_PAYMENT_STATUSES, true);
    }

    public function hasConfirmedPayment(): bool
    {
        return in_array($this->payment_status, self::CONFIRMED_PAYMENT_STATUSES, true);
    }

    public static function expireOverdue(
        ?int $listingId = null,
        ?int $ownerId = null,
        ?int $renterId = null,
        ?int $bookingId = null,
    ): int {
        $now = CarbonImmutable::now(config('app.timezone'));

        return DB::transaction(function () use ($listingId, $ownerId, $renterId, $bookingId, $now): int {
            $query = self::query()
                ->where('status', self::STATUS_ACCEPTED)
                ->whereIn('payment_status', self::UNPAID_PAYMENT_STATUSES)
                ->whereNotNull('payment_deadline_at')
                ->where('payment_deadline_at', '<=', $now);

            if ($listingId !== null) {
                $query->where('listing_id', $listingId);
            }

            if ($ownerId !== null) {
                $query->where('owner_id', $ownerId);
            }

            if ($renterId !== null) {
                $query->where('renter_id', $renterId);
            }

            if ($bookingId !== null) {
                $query->whereKey($bookingId);
            }

            $bookings = $query
                ->with([
                    'listing:id,title',
                    'owner:id,name',
                    'renter:id,name',
                ])
                ->lockForUpdate()
                ->get();

            if ($bookings->isEmpty()) {
                return 0;
            }

            $ids = $bookings->modelKeys();
            $updated = self::query()
                ->whereIn('id', $ids)
                ->where('status', self::STATUS_ACCEPTED)
                ->whereIn('payment_status', self::UNPAID_PAYMENT_STATUSES)
                ->update([
                    'status' => self::STATUS_EXPIRED,
                    'updated_at' => $now,
                ]);

            if ($updated === 0) {
                return 0;
            }

            $transitionedIds = self::query()
                ->whereIn('id', $ids)
                ->where('status', self::STATUS_EXPIRED)
                ->where('updated_at', $now)
                ->pluck('id');

            foreach ($bookings->whereIn('id', $transitionedIds) as $booking) {
                $listingTitle = $booking->listing->title;
                $message = "The unpaid booking for {$listingTitle} (Booking #{$booking->id}) expired after the payment deadline.";

                $booking->owner->notify(new BookingLifecycleNotification(
                    BookingLifecycleNotification::TYPE_EXPIRED,
                    'Booking expired',
                    $message,
                    $listingTitle,
                    $booking->id,
                    'owner',
                ));
                $booking->renter->notify(new BookingLifecycleNotification(
                    BookingLifecycleNotification::TYPE_EXPIRED,
                    'Booking expired',
                    $message,
                    $listingTitle,
                    $booking->id,
                    'renter',
                ));
            }

            return $updated;
        });
    }
}
