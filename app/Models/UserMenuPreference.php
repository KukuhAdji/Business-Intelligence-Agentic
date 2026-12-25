<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'session_id',
    'prompt_text',
    'extracted_preferences',
    'recommended_menu_ids',
    'ai_summary',
])]
class UserMenuPreference extends Model
{
    protected function casts(): array
    {
        return [
            'extracted_preferences' => 'array',
            'recommended_menu_ids' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
