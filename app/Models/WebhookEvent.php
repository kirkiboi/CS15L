<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $provider
 * @property string $provider_event_id
 * @property string $event_type
 * @property bool $livemode
 * @property string $status
 * @property \Carbon\CarbonImmutable|null $processed_at
 * @property array<string, mixed>|null $metadata
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 */
#[Fillable([
    'provider',
    'provider_event_id',
    'event_type',
    'livemode',
    'status',
    'processed_at',
    'metadata',
])]
class WebhookEvent extends Model
{
    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_IGNORED = 'ignored';

    public const STATUS_FAILED = 'failed';

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'provider' => Payment::PROVIDER_PAYMONGO,
        'livemode' => false,
        'status' => self::STATUS_PROCESSING,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'livemode' => 'boolean',
            'processed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
