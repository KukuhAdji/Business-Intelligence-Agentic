<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'alert_code',
    'forecast_run_id',
    'ingredient_id',
    'projected_demand_30d',
    'projected_demand_q90',
    'current_stock_snapshot',
    'rop_suggested',
    'projected_stockout_date',
    'recommended_order_qty',
    'split_delivery_plan',
    'severity',
    'status',
    'notified_owner_at',
])]
class StockAlert extends Model
{
    public const STATUS_NOTIFIED_OWNER = 'notified_owner';

    public const STATUS_PO_DISPATCHED = 'po_dispatched';

    public const STATUS_CONFIRMED_BY_SUPPLIER = 'confirmed_by_supplier';

    public const STATUS_RESOLVED = 'resolved';

    protected function casts(): array
    {
        return [
            'projected_demand_30d' => 'decimal:3',
            'projected_demand_q90' => 'decimal:3',
            'current_stock_snapshot' => 'decimal:3',
            'rop_suggested' => 'decimal:3',
            'projected_stockout_date' => 'date',
            'recommended_order_qty' => 'decimal:3',
            'split_delivery_plan' => 'array',
            'notified_owner_at' => 'datetime',
        ];
    }

    public function forecastRun(): BelongsTo
    {
        return $this->belongsTo(ForecastRun::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function supplierOrders(): HasMany
    {
        return $this->hasMany(SupplierOrder::class);
    }
}
