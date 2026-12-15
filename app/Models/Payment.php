<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $booking_id
 * @property string $provider
 * @property string|null $checkout_session_id
 * @property string|null $provider_payment_id
 * @property string|null $checkout_url
 * @property string $amount
 * @property string $currency
 * @property string $status
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $failed_at
 * @property string|null $provider_reference
 * @property string|null $error_message
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'booking_id',
    'provider',
    'checkout_session_id',
    'provider_payment_id',
    'checkout_url',
    'amount',
    'currency',
    'status',
    'paid_at',
    'failed_at',
    'provider_reference',
    'error_message',
])]
class Payment extends Model
{
    public const PROVIDER_PAYMONGO = 'paymongo';

    public const CURRENCY_PHP = 'PHP';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REFUNDED = 'refunded';

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'provider' => self::PROVIDER_PAYMONGO,
        'currency' => self::CURRENCY_PHP,
        'status' => self::STATUS_PENDING,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
