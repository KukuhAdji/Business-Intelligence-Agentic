<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnershipInquiry extends Model
{
    public const TYPE_SPONSORSHIP = 'sponsorship';

    public const TYPE_SUPPLIER = 'supplier';

    public const TYPE_INVESTOR = 'investor';

    public const TYPE_OPEN_TENANT = 'open_tenant';

    public const TYPE_OTHER = 'other';

    /** @var array<string, array{label: string, short_label: string, description: string, badge_class: string}> */
    public const PARTNERSHIP_TYPES = [
        self::TYPE_SPONSORSHIP => [
            'label' => 'Sponsorship',
            'short_label' => 'Sponsorship',
            'description' => 'Dukungan dana, produk, atau co-branding untuk program & ekosistem BRISE.',
            'badge_class' => 'bg-[#FDF2F8] text-[#9D174D] border-[#FBCFE8]',
        ],
        self::TYPE_SUPPLIER => [
            'label' => 'Mitra Kerja Sama / Supplier',
            'short_label' => 'Supplier',
            'description' => 'Pemasokan biji kopi, bahan baku F&B, kemasan, peralatan, atau jasa operasional.',
            'badge_class' => 'bg-[#EFF6FF] text-[#1D4ED8] border-[#BFDBFE]',
        ],
        self::TYPE_INVESTOR => [
            'label' => 'Investor',
            'short_label' => 'Investor',
            'description' => 'Pendanaan ekspansi cabang, kemitraan modal, atau kerja sama bagi hasil jangka panjang.',
            'badge_class' => 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]',
        ],
        self::TYPE_OPEN_TENANT => [
            'label' => 'Open Tenant',
            'short_label' => 'Open Tenant',
            'description' => 'Pengajuan booth/tenant produk F&B, merchandise, atau brand kolaborasi di area BRISE.',
            'badge_class' => 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]',
        ],
        self::TYPE_OTHER => [
            'label' => 'Kolaborasi Bisnis Lainnya',
            'short_label' => 'Lainnya',
            'description' => 'Bentuk kemitraan strategis lainnya di luar kategori utama.',
            'badge_class' => 'bg-sand text-ink border-[#241A15]/15',
        ],
    ];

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

    public function partnershipTypeLabel(): string
    {
        if (isset(self::PARTNERSHIP_TYPES[$this->event_type])) {
            return self::PARTNERSHIP_TYPES[$this->event_type]['label'];
        }

        return match ($this->event_type) {
            'workshop' => 'Workshop / Kelas (Lama)',
            'community_screening' => 'Screening Komunitas (Lama)',
            'acoustic_night' => 'Acoustic Night (Lama)',
            'pop_up_booth' => 'Open Tenant / Pop-Up (Lama)',
            'corporate_meeting' => 'Corporate Meeting (Lama)',
            default => ucfirst(str_replace('_', ' ', (string) $this->event_type)),
        };
    }

    public function partnershipTypeBadgeClass(): string
    {
        return self::PARTNERSHIP_TYPES[$this->event_type]['badge_class']
            ?? 'bg-sand text-ink border-[#241A15]/15';
    }

    /**
     * @return array<string, mixed>
     */
    public function businessDetails(): array
    {
        $params = is_array($this->extracted_params) ? $this->extracted_params : [];
        $details = $params['business_details'] ?? [];

        return is_array($details) ? $details : [];
    }

    public function businessParam(string $key, mixed $default = null): mixed
    {
        $params = is_array($this->extracted_params) ? $this->extracted_params : [];
        if (array_key_exists($key, $params)) {
            return $params[$key];
        }

        $details = $this->businessDetails();

        return $details[$key] ?? $default;
    }

    public function budgetLabel(): string
    {
        return match ($this->event_type) {
            self::TYPE_SPONSORSHIP => 'Nilai Sponsorship',
            self::TYPE_SUPPLIER => 'Estimasi Nilai Pasok / Kontrak',
            self::TYPE_INVESTOR => 'Estimasi Nilai Investasi',
            self::TYPE_OPEN_TENANT => 'Estimasi Biaya / Budget Sewa Tenant',
            default => 'Estimasi Nilai Kerja Sama',
        };
    }
}
