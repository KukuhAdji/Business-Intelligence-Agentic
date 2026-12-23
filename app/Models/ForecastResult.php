<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ForecastResult extends Model
{
    protected $fillable = [
        'forecast_run_id',
        'target_type',
        'target_id',
        'forecast_date',
        'q10',
        'q50',
        'q90',
        'rop_suggested',
        'confidence_status',
    ];

    protected function casts(): array
    {
        return [
            'target_id' => 'integer',
            'forecast_date' => 'date',
            'q10' => 'decimal:3',
            'q50' => 'decimal:3',
            'q90' => 'decimal:3',
            'rop_suggested' => 'decimal:3',
        ];
    }

    public function forecastRun(): BelongsTo
    {
        return $this->belongsTo(ForecastRun::class);
    }
}
