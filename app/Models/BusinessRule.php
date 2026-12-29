<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessRule extends Model
{
    protected $fillable = [
        'key',
        'label',
        'value',
        'value_type',
        'description',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function getScalar(string $key, mixed $default = null): mixed
    {
        $rule = static::query()->where('key', $key)->first();
        if (! $rule) {
            return $default;
        }

        $val = $rule->value;
        if (is_array($val)) {
            $first = reset($val);

            return $first !== false ? $first : $default;
        }

        return $val ?? $default;
    }
}
