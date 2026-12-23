<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    protected $fillable = [
        'sku',
        'name',
        'category',
        'price_idr',
        'cogs_idr',
        'margin_pct',
        'is_available',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'price_idr' => 'integer',
            'cogs_idr' => 'integer',
            'margin_pct' => 'decimal:2',
            'is_available' => 'boolean',
        ];
    }

    public function recipeBoms(): HasMany
    {
        return $this->hasMany(RecipeBom::class);
    }

    public function salesTransactions(): HasMany
    {
        return $this->hasMany(SalesTransaction::class);
    }
}
