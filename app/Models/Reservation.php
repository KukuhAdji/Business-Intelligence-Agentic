<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    protected $fillable = [
        'booking_code',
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
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'party_size' => 'integer',
            'tier' => 'integer',
            'is_vip' => 'boolean',
        ];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(CafeTable::class, 'table_id');
    }
}
