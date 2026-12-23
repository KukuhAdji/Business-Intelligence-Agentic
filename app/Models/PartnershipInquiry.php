<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnershipInquiry extends Model
{
    protected $fillable = [
        'inquiry_code',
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
        'status',
        'extracted_params',
        'fit_score',
        'draft_reply',
    ];

    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'guests_estimate' => 'integer',
            'budget_idr' => 'integer',
            'extracted_params' => 'array',
            'fit_score' => 'decimal:2',
        ];
    }
}
