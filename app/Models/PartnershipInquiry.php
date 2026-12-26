<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnershipInquiry extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_CLARIFICATION_PENDING = 'clarification_pending';

    public const STATUS_PENDING_DECISION = 'pending_decision';

    public const STATUS_APPROVED_AWAITING_CONFIRMATION = 'approved_awaiting_confirmation';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REJECTED = 'rejected';

    /** @var array<int, string> */
    public const PENDING_OWNER_STATUSES = [
        self::STATUS_NEW,
        self::STATUS_CLARIFICATION_PENDING,
        self::STATUS_PENDING_DECISION,
    ];

    protected $fillable = [
        'inquiry_code',
        'user_id',
        'organization_name',
        'contact_name',
        'contact_email',
        'contact_phone',
        'event_title',
        'event_type',
        'description',
        'requested_date',
        'guests_estimate',
        'budget_idr',
        'proposal_pdf_path',
        'status',
        'extracted_params',
        'fit_score',
        'draft_reply',
        'ai_reply_history',
        'confirmation_token_hash',
        'confirmation_expires_at',
        'partner_confirmed_at',
        'approval_email_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'guests_estimate' => 'integer',
            'budget_idr' => 'integer',
            'extracted_params' => 'array',
            'ai_reply_history' => 'array',
            'fit_score' => 'decimal:2',
            'confirmation_expires_at' => 'datetime',
            'partner_confirmed_at' => 'datetime',
            'approval_email_sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
