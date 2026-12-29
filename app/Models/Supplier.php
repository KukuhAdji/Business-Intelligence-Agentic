<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = [
        'code',
        'name',
        'contact_name',
        'phone',
        'whatsapp_number',
        'email',
        'address',
        'lead_time_days',
        'rating',
        'preference_notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'lead_time_days' => 'integer',
            'rating' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class, 'preferred_supplier_id');
    }

    public function fallbackIngredients(): HasMany
    {
        return $this->hasMany(Ingredient::class, 'fallback_supplier_id');
    }

    public function supplierOrders(): HasMany
    {
        return $this->hasMany(SupplierOrder::class);
    }

    public function communications(): HasMany
    {
        return $this->hasMany(SupplierCommunication::class);
    }
}
