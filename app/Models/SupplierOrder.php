<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'po_code',
    'supplier_id',
    'stock_alert_id',
    'items',
    'total_idr',
    'expected_delivery_date',
    'pdf_storage_path',
    'confirmation_token_hash',
    'confirmation_expires_at',
    'status',
    'approved_by_owner',
    'approved_at',
    'supplier_response_note',
    'supplier_responded_at',
    'delivered_at',
    'notes',
])]
class SupplierOrder extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENT_BY_AI = 'sent_by_ai';

    public const STATUS_CONFIRMED_BY_SUPPLIER = 'confirmed_by_supplier';

    public const STATUS_REJECTED_BY_SUPPLIER = 'rejected_by_supplier';

    public const STATUS_EXPIRED_UNCONFIRMED = 'expired_unconfirmed';

    public const STATUS_DELIVERED = 'delivered';

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'total_idr' => 'integer',
            'expected_delivery_date' => 'date',
            'confirmation_expires_at' => 'datetime',
            'approved_at' => 'datetime',
            'supplier_responded_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function stockAlert(): BelongsTo
    {
        return $this->belongsTo(StockAlert::class);
    }

    public function ownerApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_owner');
    }

    public function communications(): HasMany
    {
        return $this->hasMany(SupplierCommunication::class);
    }
}
