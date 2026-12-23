<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tool_name',
        'actor_type',
        'actor_id',
        'tier',
        'input_summary',
        'output_summary',
        'status',
        'execution_ms',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'actor_id' => 'integer',
            'tier' => 'integer',
            'input_summary' => 'array',
            'output_summary' => 'array',
            'execution_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
