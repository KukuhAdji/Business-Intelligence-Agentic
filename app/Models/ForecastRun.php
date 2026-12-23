<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForecastRun extends Model
{
    protected $fillable = [
        'run_code',
        'horizon_days',
        'model_used',
        'wape',
        'mae',
        'confidence_status',
        'status',
        'notes',
        'run_at',
    ];

    protected function casts(): array
    {
        return [
            'horizon_days' => 'integer',
            'wape' => 'decimal:4',
            'mae' => 'decimal:4',
            'run_at' => 'datetime',
        ];
    }

    public function results(): HasMany
    {
        return $this->hasMany(ForecastResult::class);
    }
}
