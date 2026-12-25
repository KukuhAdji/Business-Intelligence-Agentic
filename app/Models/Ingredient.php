<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ingredient extends Model
{
    protected $fillable = [
        'sku',
        'name',
        'unit',
        'current_stock',
        'reorder_point',
        'unit_cost_idr',
        'shelf_life_days',
        'category',
        'preferred_supplier_id',
        'fallback_supplier_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'current_stock' => 'decimal:3',
            'reorder_point' => 'decimal:3',
            'unit_cost_idr' => 'integer',
            'shelf_life_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    public function fallbackSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'fallback_supplier_id');
    }

    public function recipeBoms(): HasMany
    {
        return $this->hasMany(RecipeBom::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function stockAlerts(): HasMany
    {
        return $this->hasMany(StockAlert::class);
    }
}
