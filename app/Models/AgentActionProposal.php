<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentActionProposal extends Model
{
    public const STATUS_PENDING_APPROVAL = 'pending_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXECUTED = 'executed';

    protected $fillable = [
        'proposal_code',
        'proposal_type',
        'tier',
        'status',
        'title',
        'summary',
        'payload',
        'edited_payload',
        'confidence_level',
        'is_escalated_by_gate',
        'rejection_reason',
        'ai_proposal_ref',
        'decided_by',
        'decided_at',
        'executed_at',
        'latency_ms',
    ];

    protected function casts(): array
    {
        return [
            'tier' => 'integer',
            'payload' => 'array',
            'edited_payload' => 'array',
            'is_escalated_by_gate' => 'boolean',
            'decided_at' => 'datetime',
            'executed_at' => 'datetime',
            'latency_ms' => 'integer',
        ];
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
