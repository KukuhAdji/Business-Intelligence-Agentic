<?php

namespace App\Services;

use App\Contracts\AiServiceInterface;
use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\AgentMemory;
use App\Models\AppNotification;
use App\Models\CafeTable;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PartnershipTriageService
{
    public const CONFIRMATION_TTL_HOURS = 48;

    public function __construct(
        private readonly AiServiceInterface $aiService,
        private readonly AgenticEmailService $emailService,
        private readonly ReservationBookingService $bookingService,
    ) {}

    public function sanitizeText(?string $input, int $maxLength = 4000): string
    {
        if ($input === null) {
            return '';
        }

        $clean = strip_tags($input);
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? $clean;
        $clean = preg_replace('/[ \t]+/', ' ', $clean) ?? $clean;
        $clean = preg_replace("/\R{3,}/", "\n\n", $clean) ?? $clean;

        return Str::limit(trim($clean), $maxLength, '');
    }

    /**
     * Mark approved partnerships as expired when the 2x24h confirmation deadline has elapsed,
     * and release any linked unconfirmed held room reservation.
     */
    public function expireOverduePartnerships(): int
    {
        $overdue = PartnershipInquiry::query()
            ->where('status', PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION)
            ->whereNotNull('confirmation_expires_at')
            ->where('confirmation_expires_at', '<=', now())
            ->get();

        if ($overdue->isEmpty()) {
            return 0;
        }

        $expiredCount = 0;

        foreach ($overdue as $item) {
            DB::transaction(function () use ($item, &$expiredCount): void {
                $locked = PartnershipInquiry::query()
                    ->whereKey($item->id)
                    ->where('status', PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION)
                    ->whereNotNull('confirmation_expires_at')
                    ->where('confirmation_expires_at', '<=', now())
                    ->lockForUpdate()
                    ->first();

                if (! $locked) {
                    return;
                }

                $locked->update([
                    'status' => PartnershipInquiry::STATUS_EXPIRED,
                ]);

                $lockedCode = is_array($locked->extracted_params)
                    ? ($locked->extracted_params['locked_booking_code'] ?? null)
                    : null;

                if (is_string($lockedCode) && $lockedCode !== '') {
                    Reservation::query()
                        ->where('booking_code', $lockedCode)
                        ->where('status', Reservation::STATUS_AWAITING_CONFIRMATION)
                        ->delete();
                }

                AppNotification::create([
                    'recipient_id' => null,
                    'role_target' => User::ROLE_OWNER,
                    'type' => 'partnership_expired',
                    'title' => "Konfirmasi Kerja Sama Kedaluwarsa: {$locked->inquiry_code}",
                    'body' => "{$locked->organization_name} tidak mengonfirmasi email dalam 2x24 jam. Status diubah menjadi kedaluwarsa dan slot ruang sementara dilepas.",
                    'action_url' => '/owner/keputusan-bisnis',
                    'payload' => ['inquiry_code' => $locked->inquiry_code],
                ]);

                AgentAuditLog::create([
                    'tool_name' => 'agentic_auto_expire_partnership',
                    'actor_type' => 'agent',
                    'actor_id' => null,
                    'tier' => 2,
                    'input_summary' => [
                        'inquiry_code' => $locked->inquiry_code,
                        'organization_name' => $locked->organization_name,
                        'contact_email' => $locked->contact_email,
                    ],
                    'output_summary' => [
                        'status' => PartnershipInquiry::STATUS_EXPIRED,
                        'released_booking_code' => $lockedCode,
                    ],
                    'status' => 'success',
                    'execution_ms' => 10,
                    'created_at' => now(),
                ]);

                $expiredCount++;
            });
        }

        return $expiredCount;
    }

    /**
     * Store public partnership inquiry immediately with status pending Owner confirmation,
     * run AI fit triage, and notify Owner (email is sent ONLY after Owner approves).
     *
     * @param  array<string, mixed>  $validated
     * @return array{inquiry: PartnershipInquiry, ai_connected: bool, response_time_ms: int}
     */
    public function submitPublicInquiry(array $validated, ?UploadedFile $proposalFile = null, ?int $userId = null): array
    {
        $startedAt = microtime(true);

        $orgName = $this->sanitizeText((string) ($validated['organization_name'] ?? ''), 150);
        $contactName = $this->sanitizeText((string) ($validated['contact_name'] ?? ''), 100);
        $contactEmail = strtolower($this->sanitizeText((string) ($validated['contact_email'] ?? ''), 120));
        $contactPhone = $this->sanitizeText((string) ($validated['contact_phone'] ?? ''), 40);
        $companyProfileUrl = $this->sanitizeText((string) ($validated['company_profile_url'] ?? ''), 255);
        $eventTitle = $this->sanitizeText((string) ($validated['event_title'] ?? ''), 180);
        $eventType = $this->sanitizeText((string) ($validated['event_type'] ?? PartnershipInquiry::TYPE_SPONSORSHIP), 64);
        $partnershipDuration = $this->sanitizeText((string) ($validated['partnership_duration'] ?? ''), 120);
        $description = $this->sanitizeText((string) ($validated['description'] ?? ''), 4000);
        $spaceNeeds = $this->sanitizeText((string) ($validated['space_needs'] ?? ''), 255);
        $revenueShareScheme = $this->sanitizeText((string) ($validated['revenue_share_scheme'] ?? ''), 255);

        $businessDetails = $this->extractBusinessDetails($eventType, $validated);
        $typeLabel = PartnershipInquiry::PARTNERSHIP_TYPES[$eventType]['label'] ?? ucfirst(str_replace('_', ' ', $eventType));

        $attachmentMeta = null;
        $proposalPdfPath = null;
        $extractedFileText = '';

        if ($proposalFile !== null) {
            $storedPath = $proposalFile->store('partnership-proposals', 'public');
            $proposalPdfPath = $storedPath;
            $ext = strtolower($proposalFile->getClientOriginalExtension());
            $attachmentMeta = [
                'original_name' => $this->sanitizeText($proposalFile->getClientOriginalName(), 120),
                'extension' => $ext,
                'size_kb' => max(1, (int) ceil(($proposalFile->getSize() ?? 0) / 1024)),
                'stored_path' => $storedPath,
            ];

            if ($ext === 'txt') {
                $rawContent = @file_get_contents($proposalFile->getRealPath());
                if (is_string($rawContent)) {
                    $extractedFileText = $this->sanitizeText($rawContent, 3000);
                }
            }
        }

        $combinedDescription = $description;
        if ($extractedFileText !== '') {
            $combinedDescription = trim($combinedDescription."\n\n[Ringkasan Berkas Proposal]\n".$extractedFileText);
        }

        $extractedParams = array_filter([
            'partnership_type_label' => $typeLabel,
            'company_profile_url' => $companyProfileUrl !== '' ? $companyProfileUrl : null,
            'partnership_duration' => $partnershipDuration !== '' ? $partnershipDuration : null,
            'space_needs' => $spaceNeeds !== '' ? $spaceNeeds : null,
            'revenue_share_scheme' => $revenueShareScheme !== '' ? $revenueShareScheme : null,
            'business_details' => $businessDetails !== [] ? $businessDetails : null,
            'attachment' => $attachmentMeta,
        ], fn ($v) => $v !== null);

        $inquiry = PartnershipInquiry::create([
            'inquiry_code' => $this->generateInquiryCode(),
            'user_id' => null,
            'organization_name' => $orgName,
            'contact_name' => $contactName,
            'contact_email' => $contactEmail !== '' ? $contactEmail : null,
            'contact_phone' => $contactPhone,
            'event_title' => $eventTitle,
            'event_type' => $eventType !== '' ? $eventType : PartnershipInquiry::TYPE_SPONSORSHIP,
            'description' => $combinedDescription !== '' ? $combinedDescription : 'Pengajuan proposal kerja sama bisnis melalui portal publik.',
            'requested_date' => ! empty($validated['requested_date']) ? $validated['requested_date'] : null,
            'guests_estimate' => isset($validated['guests_estimate']) && $validated['guests_estimate'] !== '' ? (int) $validated['guests_estimate'] : null,
            'budget_idr' => isset($validated['budget_idr']) && $validated['budget_idr'] !== '' ? (int) $validated['budget_idr'] : null,
            'proposal_pdf_path' => $proposalPdfPath,
            'status' => PartnershipInquiry::STATUS_PENDING_DECISION,
            'extracted_params' => $extractedParams,
        ]);

        $valueSummary = $inquiry->budget_idr !== null
            ? 'Nilai proposal: Rp '.number_format($inquiry->budget_idr, 0, ',', '.')
            : 'Nilai proposal: Menunggu diskusi';
        $targetSummary = $inquiry->requested_date
            ? ' Target mulai: '.$inquiry->requested_date->translatedFormat('d M Y').'.'
            : '';

        AppNotification::create([
            'recipient_id' => null,
            'role_target' => User::ROLE_OWNER,
            'type' => 'partnership_new',
            'title' => "Pengajuan {$typeLabel} Baru: {$inquiry->organization_name}",
            'body' => "{$inquiry->event_title} ({$valueSummary}).{$targetSummary} Menunggu persetujuan Pemilik sebelum email konfirmasi 2x24 jam dikirim.",
            'action_url' => '/owner/keputusan-bisnis',
            'payload' => ['inquiry_code' => $inquiry->inquiry_code, 'event_type' => $inquiry->event_type],
        ]);

        $aiConnected = false;
        try {
            $aiResult = $this->aiService->evaluatePartnershipInquiry($inquiry->id, [
                'inquiry_code' => $inquiry->inquiry_code,
                'organization_name' => $inquiry->organization_name,
                'company_profile_url' => $companyProfileUrl,
                'event_title' => $inquiry->event_title,
                'event_type' => $inquiry->event_type,
                'partnership_type_label' => $typeLabel,
                'partnership_duration' => $partnershipDuration,
                'description' => $inquiry->description,
                'requested_date' => $inquiry->requested_date?->toDateString(),
                'guests_estimate' => $inquiry->guests_estimate,
                'budget_idr' => $inquiry->budget_idr,
                'space_needs' => $spaceNeeds,
                'revenue_share_scheme' => $revenueShareScheme,
                'business_details' => $businessDetails,
            ]);

            $aiConnected = (bool) ($aiResult['ai_connected'] ?? false);

            if ($aiConnected || isset($aiResult['fit_score'])) {
                $aiExtracted = is_array($aiResult['extracted_params'] ?? null) ? $aiResult['extracted_params'] : [];
                $mergedParams = array_merge($inquiry->extracted_params ?? [], $aiExtracted);

                $inquiry->update([
                    'fit_score' => $aiResult['fit_score'] ?? null,
                    'extracted_params' => $mergedParams,
                    'draft_reply' => $aiResult['draft_reply'] ?? null,
                    'status' => PartnershipInquiry::STATUS_PENDING_DECISION,
                ]);
            }
        } catch (Throwable) {
            $aiConnected = false;
        }

        $responseTimeMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));

        AgentAuditLog::create([
            'tool_name' => 'partnership_triage_agent',
            'actor_type' => 'agent',
            'actor_id' => null,
            'tier' => 1,
            'input_summary' => [
                'inquiry_code' => $inquiry->inquiry_code,
                'event_type' => $inquiry->event_type,
                'guests_estimate' => $inquiry->guests_estimate,
                'contact_email' => $inquiry->contact_email,
            ],
            'output_summary' => [
                'status' => $inquiry->status,
                'fit_score' => $inquiry->fit_score,
                'ai_connected' => $aiConnected,
            ],
            'status' => $aiConnected ? 'success' : 'failed',
            'execution_ms' => $responseTimeMs,
            'created_at' => now(),
        ]);

        return [
            'inquiry' => $inquiry->fresh(),
            'ai_connected' => $aiConnected,
            'response_time_ms' => $responseTimeMs,
        ];
    }

    /**
     * Tier 3 action (Owner ONLY):
     * - Approve: transitions to approved_awaiting_confirmation, optionally holds room for 48h,
     *   and sends SMTP email to applicant with 2x24h confirmation button.
     * - Reject: transitions to rejected and stores rejection_reason in agent_memories.
     *
     * @return array{inquiry: PartnershipInquiry, email_sent: bool, email_error: ?string, held_reservation: ?Reservation}
     */
    public function decideFinal(
        PartnershipInquiry $inquiry,
        User $actor,
        string $decision,
        ?int $tableId = null,
        ?Carbon $startTime = null,
        ?Carbon $endTime = null,
        ?string $rejectionReason = null,
    ): array {
        $startedAt = microtime(true);

        $this->bookingService->purgeExpiredUnconfirmedBookings();
        $this->expireOverduePartnerships();

        if ($decision === 'reject') {
            $updated = DB::transaction(function () use ($inquiry, $actor, $rejectionReason, $startedAt): PartnershipInquiry {
                $locked = PartnershipInquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
                if (! in_array($locked->status, PartnershipInquiry::PENDING_OWNER_STATUSES, true)) {
                    throw ValidationException::withMessages([
                        'decision' => "Pengajuan {$locked->inquiry_code} sudah diproses sebelumnya (status: {$locked->status}).",
                    ]);
                }
                $reason = $this->sanitizeText((string) $rejectionReason, 1000);
                if ($reason === '') {
                    throw ValidationException::withMessages([
                        'rejection_reason' => 'Alasan penolakan wajib diisi.',
                    ]);
                }

                $locked->update([
                    'status' => PartnershipInquiry::STATUS_REJECTED,
                    'extracted_params' => array_merge($locked->extracted_params ?? [], [
                        'rejection_reason' => $reason,
                        'decided_by' => $actor->name,
                    ]),
                ]);

                $this->syncDecisionProposal($locked->inquiry_code, AgentActionProposal::STATUS_REJECTED, $actor, $reason);

                AgentMemory::create([
                    'category' => 'rejection_reason',
                    'reference_type' => 'partnership_inquiry',
                    'reference_id' => $locked->id,
                    'content' => "Kemitraan {$locked->inquiry_code} ({$locked->organization_name}) ditolak: {$reason}",
                    'created_by' => $actor->id,
                ]);

                AgentAuditLog::create([
                    'tool_name' => 'partnership_final_decision',
                    'actor_type' => 'user',
                    'actor_id' => $actor->id,
                    'tier' => 3,
                    'input_summary' => ['inquiry_code' => $locked->inquiry_code, 'decision' => 'reject'],
                    'output_summary' => ['status' => PartnershipInquiry::STATUS_REJECTED, 'rejection_reason' => $reason],
                    'status' => 'success',
                    'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                    'created_at' => now(),
                ]);

                return $locked->fresh();
            });

            return [
                'inquiry' => $updated,
                'email_sent' => false,
                'email_error' => null,
                'held_reservation' => null,
            ];
        }

        $plainToken = Str::random(48);
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = now()->addHours(self::CONFIRMATION_TTL_HOURS);

        [$updatedInquiry, $heldReservation] = DB::transaction(function () use (
            $inquiry,
            $actor,
            $tableId,
            $startTime,
            $endTime,
            $tokenHash,
            $expiresAt,
            $startedAt,
        ): array {
            $locked = PartnershipInquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
            if (! in_array($locked->status, PartnershipInquiry::PENDING_OWNER_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'decision' => "Pengajuan {$locked->inquiry_code} sudah diproses sebelumnya (status: {$locked->status}).",
                ]);
            }
            $heldReservation = null;
            $lockedBookingCode = null;

            if ($tableId !== null && $startTime !== null && $endTime !== null) {
                $table = CafeTable::query()->whereKey($tableId)->lockForUpdate()->firstOrFail();

                $hasConflict = Reservation::query()
                    ->where('table_id', $table->id)
                    ->whereIn('status', Reservation::ACTIVE_LOCK_STATUSES)
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime)
                    ->lockForUpdate()
                    ->exists();

                if ($hasConflict) {
                    throw ValidationException::withMessages([
                        'table_id' => "Ruang {$table->code} ({$table->name}) sudah terisi pada jam tersebut. Pilih ruang atau jam lain.",
                    ]);
                }

                $lockedBookingCode = $this->generateUniqueBookingCode();
                $heldReservation = Reservation::create([
                    'booking_code' => $lockedBookingCode,
                    'user_id' => null,
                    'customer_name' => "{$locked->organization_name} ({$locked->contact_name})",
                    'contact' => $locked->contact_phone,
                    'customer_email' => $locked->contact_email,
                    'table_id' => $table->id,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'party_size' => max(1, (int) ($locked->guests_estimate ?? 10)),
                    'status' => Reservation::STATUS_AWAITING_CONFIRMATION,
                    'tier' => 3,
                    'is_vip' => true,
                    'notes' => "Ruang acara kemitraan {$locked->inquiry_code}: {$locked->event_title} (menunggu konfirmasi email mitra 2x24 jam)",
                    'confirmation_channel' => 'email_smtp',
                    'confirmation_expires_at' => $expiresAt,
                ]);
                $heldReservation->load('table');
            }

            $locked->update([
                'status' => PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION,
                'confirmation_token_hash' => $tokenHash,
                'confirmation_expires_at' => $expiresAt,
                'extracted_params' => array_merge($locked->extracted_params ?? [], array_filter([
                    'locked_booking_code' => $lockedBookingCode,
                    'decided_by' => $actor->name,
                ])),
            ]);

            $this->syncDecisionProposal($locked->inquiry_code, AgentActionProposal::STATUS_EXECUTED, $actor);

            AgentAuditLog::create([
                'tool_name' => 'partnership_final_decision',
                'actor_type' => 'user',
                'actor_id' => $actor->id,
                'tier' => 3,
                'input_summary' => [
                    'inquiry_code' => $locked->inquiry_code,
                    'decision' => 'approve',
                    'table_id' => $tableId,
                ],
                'output_summary' => [
                    'status' => PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION,
                    'locked_booking_code' => $lockedBookingCode,
                    'confirmation_expires_at' => $expiresAt->toIso8601String(),
                ],
                'status' => 'success',
                'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                'created_at' => now(),
            ]);

            return [$locked->fresh(), $heldReservation];
        });

        // Send 2x24h confirmation SMTP email outside DB transaction.
        $emailResult = $this->emailService->sendPartnershipApproval($updatedInquiry, $plainToken, $heldReservation);

        return [
            'inquiry' => $updatedInquiry->fresh(),
            'email_sent' => $emailResult['sent'],
            'email_error' => $emailResult['error'],
            'held_reservation' => $heldReservation,
        ];
    }

    /**
     * Confirm an Owner-approved partnership via 1-click email token within the 2x24h window.
     *
     * @return array{state: 'confirmed'|'already_confirmed'|'expired'|'invalid', inquiry: ?PartnershipInquiry, reservation: ?Reservation}
     */
    public function confirmByEmailToken(string $plainToken): array
    {
        $this->expireOverduePartnerships();

        $tokenHash = hash('sha256', trim($plainToken));

        return DB::transaction(function () use ($tokenHash): array {
            $inquiry = PartnershipInquiry::query()
                ->where('confirmation_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $inquiry) {
                return [
                    'state' => 'invalid',
                    'inquiry' => null,
                    'reservation' => null,
                ];
            }

            $lockedCode = is_array($inquiry->extracted_params)
                ? ($inquiry->extracted_params['locked_booking_code'] ?? null)
                : null;
            $reservation = is_string($lockedCode) && $lockedCode !== ''
                ? Reservation::query()->with('table')->where('booking_code', $lockedCode)->lockForUpdate()->first()
                : null;

            if (in_array($inquiry->status, [PartnershipInquiry::STATUS_CONFIRMED, PartnershipInquiry::STATUS_APPROVED], true)) {
                return [
                    'state' => 'already_confirmed',
                    'inquiry' => $inquiry,
                    'reservation' => $reservation,
                ];
            }

            if ($inquiry->status === PartnershipInquiry::STATUS_EXPIRED || ($inquiry->confirmation_expires_at && $inquiry->confirmation_expires_at->isPast())) {
                if ($inquiry->status !== PartnershipInquiry::STATUS_EXPIRED) {
                    $inquiry->update(['status' => PartnershipInquiry::STATUS_EXPIRED]);
                }
                if ($reservation && $reservation->status === Reservation::STATUS_AWAITING_CONFIRMATION) {
                    $reservation->delete();
                    $reservation = null;
                }

                return [
                    'state' => 'expired',
                    'inquiry' => $inquiry->fresh(),
                    'reservation' => null,
                ];
            }

            if ($inquiry->status !== PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION) {
                return [
                    'state' => 'invalid',
                    'inquiry' => $inquiry,
                    'reservation' => $reservation,
                ];
            }

            $inquiry->update([
                'status' => PartnershipInquiry::STATUS_CONFIRMED,
                'partner_confirmed_at' => now(),
            ]);

            if ($reservation && $reservation->status === Reservation::STATUS_AWAITING_CONFIRMATION) {
                $reservation->update([
                    'status' => Reservation::STATUS_CONFIRMED,
                    'confirmed_at' => now(),
                ]);
                $reservation = $reservation->fresh(['table']);
            }

            foreach ([User::ROLE_OWNER, User::ROLE_MANAGER] as $roleTarget) {
                AppNotification::create([
                    'recipient_id' => null,
                    'role_target' => $roleTarget,
                    'type' => 'partnership_confirmed',
                    'title' => "Kerja Sama Dikonfirmasi Mitra: {$inquiry->inquiry_code}",
                    'body' => "{$inquiry->organization_name} ({$inquiry->event_title}) telah mengonfirmasi persetujuan kerja sama melalui email.",
                    'action_url' => $roleTarget === User::ROLE_OWNER ? '/owner/keputusan-bisnis' : '/manager/operasional-ruang',
                    'payload' => ['inquiry_code' => $inquiry->inquiry_code],
                ]);
            }

            AgentAuditLog::create([
                'tool_name' => 'partnership_email_confirmed',
                'actor_type' => 'agent',
                'actor_id' => null,
                'tier' => 3,
                'input_summary' => [
                    'inquiry_code' => $inquiry->inquiry_code,
                    'contact_email' => $inquiry->contact_email,
                ],
                'output_summary' => [
                    'status' => PartnershipInquiry::STATUS_CONFIRMED,
                    'booking_code' => $reservation?->booking_code,
                ],
                'status' => 'success',
                'execution_ms' => 15,
                'created_at' => now(),
            ]);

            return [
                'state' => 'confirmed',
                'inquiry' => $inquiry->fresh(),
                'reservation' => $reservation,
            ];
        });
    }

    private function syncDecisionProposal(string $inquiryCode, string $status, User $actor, ?string $reason = null): void
    {
        $proposal = AgentActionProposal::query()
            ->where('proposal_type', 'partnership_decision')
            ->where('status', AgentActionProposal::STATUS_PENDING_APPROVAL)
            ->where('payload->inquiry_code', $inquiryCode)
            ->first();

        if (! $proposal) {
            return;
        }

        $proposal->update([
            'status' => $status,
            'decided_by' => $actor->id,
            'decided_at' => now(),
            'executed_at' => $status === AgentActionProposal::STATUS_EXECUTED ? now() : null,
            'rejection_reason' => $reason,
        ]);
    }

    private function generateInquiryCode(): string
    {
        do {
            $code = 'PRT-'.now()->format('Ym').'-'.strtoupper(Str::random(4));
        } while (PartnershipInquiry::where('inquiry_code', $code)->exists());

        return $code;
    }

    private function generateUniqueBookingCode(): string
    {
        do {
            $code = 'RSV-'.strtoupper(Str::random(6));
        } while (Reservation::where('booking_code', $code)->exists());

        return $code;
    }

    /**
     * Extract and sanitize category-specific business partnership attributes.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function extractBusinessDetails(string $eventType, array $validated): array
    {
        $fields = match ($eventType) {
            PartnershipInquiry::TYPE_SPONSORSHIP => [
                'sponsorship_tier' => 120,
                'brand_benefit' => 500,
                'target_audience' => 255,
            ],
            PartnershipInquiry::TYPE_SUPPLIER => [
                'supply_category' => 150,
                'moq_and_capacity' => 255,
                'unit_price_range' => 150,
            ],
            PartnershipInquiry::TYPE_INVESTOR => [
                'investment_scheme' => 150,
                'expected_roi' => 150,
                'investor_background' => 255,
            ],
            PartnershipInquiry::TYPE_OPEN_TENANT => [
                'tenant_product_type' => 150,
                'booth_size_needs' => 150,
                'operational_hours' => 120,
            ],
            default => [],
        };

        $details = [];
        foreach ($fields as $key => $maxLen) {
            $val = $this->sanitizeText(isset($validated[$key]) ? (string) $validated[$key] : null, $maxLen);
            if ($val !== '') {
                $details[$key] = $val;
            }
        }

        if ($eventType === PartnershipInquiry::TYPE_SUPPLIER && isset($validated['lead_time_days']) && $validated['lead_time_days'] !== '') {
            $details['lead_time_days'] = (int) $validated['lead_time_days'];
        }

        return $details;
    }
}
