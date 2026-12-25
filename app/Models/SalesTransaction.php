<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTransaction extends Model
{
    protected $fillable = [
        'transaction_code',
        'menu_item_id',
        'quantity',
        'unit_price_idr',
        'total_idr',
        'discount_idr',
        'payment_method',
        'sold_at',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_idr' => 'integer',
            'total_idr' => 'integer',
            'discount_idr' => 'integer',
            'sold_at' => 'datetime',
        ];
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
