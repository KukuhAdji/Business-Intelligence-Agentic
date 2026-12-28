<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'thread_id',
    'thread_title',
    'message_text',
    'intent',
    'tool_steps',
    'execution_result',
    'reply_text',
    'status',
    'execution_ms',
])]
class ManagerChatSession extends Model
{
    protected function casts(): array
    {
        return [
            'tool_steps' => 'array',
            'execution_result' => 'array',
            'execution_ms' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
