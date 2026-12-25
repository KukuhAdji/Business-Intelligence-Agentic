<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    protected $fillable = [
        'booking_code',
        'user_id',
        'customer_name',
        'contact',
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
        'checked_in_at',
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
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
