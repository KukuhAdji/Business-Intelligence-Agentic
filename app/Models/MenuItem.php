<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    protected $fillable = [
        'sku',
        'name',
        'slug',
        'category',
        'display_category',
        'category_slug',
        'price_idr',
        'cogs_idr',
        'margin_pct',
        'is_available',
        'description',
        'taste_tags',
        'dietary_tags',
        'image_path',
        'is_featured',
        'promo_bundle_meta',
    ];

    protected function casts(): array
    {
        return [
            'price_idr' => 'integer',
            'cogs_idr' => 'integer',
            'margin_pct' => 'decimal:2',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'taste_tags' => 'array',
            'dietary_tags' => 'array',
            'promo_bundle_meta' => 'array',
        ];
    }

    public function imageUrl(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        if (str_starts_with($this->image_path, 'http://') || str_starts_with($this->image_path, 'https://')) {
            return $this->image_path;
        }

        $normalized = ltrim(str_replace('\\', '/', $this->image_path), '/');
        if (file_exists(public_path($normalized))) {
            $encoded = implode('/', array_map('rawurlencode', explode('/', $normalized)));

            return asset($encoded);
        }

        if (file_exists(storage_path('app/public/'.$normalized))) {
            return asset('storage/'.$normalized);
        }

        return null;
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
