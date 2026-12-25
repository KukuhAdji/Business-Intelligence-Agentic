<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnershipInquiry extends Model
{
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
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
