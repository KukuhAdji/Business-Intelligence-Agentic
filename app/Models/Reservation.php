<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    public const STATUS_AWAITING_CONFIRMATION = 'awaiting_confirmation';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_ESCALATED = 'escalated';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const ACTIVE_LOCK_STATUSES = [
        self::STATUS_AWAITING_CONFIRMATION,
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_CONFIRMED,
    ];

    protected $fillable = [
        'booking_code',
        'user_id',
        'customer_name',
        'contact',
        'customer_email',
        'table_id',
        'start_time',
        'end_time',
        'party_size',
        'status',
        'tier',
        'is_vip',
        'notes',
        'preselected_menus',
        'confirmation_channel',
        'confirmation_token_hash',
        'confirmation_expires_at',
        'confirmed_at',
        'confirmation_email_sent_at',
        'checked_in_at',
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'confirmation_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'confirmation_email_sent_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'party_size' => 'integer',
            'tier' => 'integer',
            'is_vip' => 'boolean',
            'preselected_menus' => 'array',
        ];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(CafeTable::class, 'table_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
