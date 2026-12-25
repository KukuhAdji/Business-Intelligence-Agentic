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
    public function __construct(
        private readonly AiServiceInterface $aiService,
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
     * Store public partnership inquiry, run AI triage, and queue Tier 2 clarification proposal.
     *
     * @param  array<string, mixed>  $validated
     * @return array{inquiry: PartnershipInquiry, ai_connected: bool, response_time_ms: int}
     */
    public function submitPublicInquiry(array $validated, ?UploadedFile $proposalFile = null, ?int $userId = null): array
    {
        $startedAt = microtime(true);

        $orgName = $this->sanitizeText((string) ($validated['organization_name'] ?? ''), 150);
        $contactName = $this->sanitizeText((string) ($validated['contact_name'] ?? ''), 100);
        $contactEmail = $this->sanitizeText((string) ($validated['contact_email'] ?? ''), 120);
        $contactPhone = $this->sanitizeText((string) ($validated['contact_phone'] ?? ''), 40);
        $eventTitle = $this->sanitizeText((string) ($validated['event_title'] ?? ''), 180);
        $eventType = $this->sanitizeText((string) ($validated['event_type'] ?? 'community_event'), 64);
        $description = $this->sanitizeText((string) ($validated['description'] ?? ''), 4000);
        $spaceNeeds = $this->sanitizeText((string) ($validated['space_needs'] ?? ''), 255);
        $revenueShareScheme = $this->sanitizeText((string) ($validated['revenue_share_scheme'] ?? ''), 255);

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

        $inquiry = PartnershipInquiry::create([
            'inquiry_code' => $this->generateInquiryCode(),
            'user_id' => $userId,
            'organization_name' => $orgName,
            'contact_name' => $contactName,
            'contact_email' => $contactEmail !== '' ? $contactEmail : null,
            'contact_phone' => $contactPhone,
            'event_title' => $eventTitle,
            'event_type' => $eventType !== '' ? $eventType : 'community_event',
            'description' => $combinedDescription !== '' ? $combinedDescription : 'Pengajuan proposal kerja sama melalui halaman pelanggan.',
            'requested_date' => $validated['requested_date'] ?? null,
            'guests_estimate' => isset($validated['guests_estimate']) ? (int) $validated['guests_estimate'] : null,
            'budget_idr' => isset($validated['budget_idr']) ? (int) $validated['budget_idr'] : null,
            'proposal_pdf_path' => $proposalPdfPath,
            'status' => 'new',
            'extracted_params' => array_filter([
                'space_needs' => $spaceNeeds !== '' ? $spaceNeeds : null,
                'revenue_share_scheme' => $revenueShareScheme !== '' ? $revenueShareScheme : null,
                'attachment' => $attachmentMeta,
            ], fn ($v) => $v !== null),
        ]);

        AppNotification::create([
            'recipient_id' => null,
            'role_target' => User::ROLE_OWNER,
            'type' => 'partnership_new',
            'title' => "Pengajuan Kerja Sama Baru: {$inquiry->organization_name}",
            'body' => "{$inquiry->event_title} ({$inquiry->guests_estimate} peserta) diajukan untuk {$inquiry->requested_date?->translatedFormat('d M Y')}.",
            'action_url' => '/owner/keputusan-bisnis',
            'payload' => ['inquiry_code' => $inquiry->inquiry_code],
        ]);

        $aiConnected = false;
        try {
            $aiResult = $this->aiService->evaluatePartnershipInquiry($inquiry->id, [
                'inquiry_code' => $inquiry->inquiry_code,
                'organization_name' => $inquiry->organization_name,
                'event_title' => $inquiry->event_title,
                'event_type' => $inquiry->event_type,
                'description' => $inquiry->description,
                'requested_date' => $inquiry->requested_date?->toDateString(),
                'guests_estimate' => $inquiry->guests_estimate,
                'budget_idr' => $inquiry->budget_idr,
                'space_needs' => $spaceNeeds,
                'revenue_share_scheme' => $revenueShareScheme,
            ]);

            $aiConnected = (bool) ($aiResult['ai_connected'] ?? false);

            if ($aiConnected || isset($aiResult['fit_score'])) {
                $aiExtracted = is_array($aiResult['extracted_params'] ?? null) ? $aiResult['extracted_params'] : [];
                $mergedParams = array_merge($inquiry->extracted_params ?? [], $aiExtracted);

                $inquiry->update([
                    'fit_score' => $aiResult['fit_score'] ?? null,
                    'extracted_params' => $mergedParams,
                    'draft_reply' => $aiResult['draft_reply'] ?? null,
                    'status' => 'clarification_pending',
                ]);

                // Queue Tier 2 clarification proposal
                AgentActionProposal::create([
                    'proposal_code' => 'PRP-'.now()->format('Ym').'-'.strtoupper(Str::random(4)),
                    'proposal_type' => 'partnership_reply',
                    'tier' => 2,
                    'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
                    'title' => "Balasan Klarifikasi Awal: {$inquiry->organization_name}",
                    'summary' => "Draf balasan klarifikasi untuk {$inquiry->event_title} (Fit Score: ".number_format((float) ($inquiry->fit_score ?? 0), 1).'/100).',
                    'payload' => [
                        'inquiry_code' => $inquiry->inquiry_code,
                        'recipient_email' => $inquiry->contact_email,
                        'recipient_phone' => $inquiry->contact_phone,
                        'draft_message' => (string) ($aiResult['draft_reply'] ?? ''),
                        'fit_score' => $inquiry->fit_score,
                    ],
                    'confidence_level' => 'high_confidence',
                    'is_escalated_by_gate' => false,
                    'ai_proposal_ref' => (string) ($aiResult['ai_proposal_ref'] ?? 'ai-partner-'.$inquiry->id),
                    'latency_ms' => (int) ($aiResult['latency_ms'] ?? 150),
                ]);
            }
        } catch (Throwable $e) {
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
     * Tier 2 action (Store Manager / Owner): send/approve clarification reply & escalate to Tier 3 Owner decision.
     */
    public function approveClarificationReply(PartnershipInquiry $inquiry, User $actor, string $replyMessage): PartnershipInquiry
    {
        $startedAt = microtime(true);
        $cleanReply = $this->sanitizeText($replyMessage, 2500);

        return DB::transaction(function () use ($inquiry, $actor, $cleanReply, $startedAt): PartnershipInquiry {
            $locked = PartnershipInquiry::query()->lockForUpdate()->findOrFail($inquiry->id);

            $locked->update([
                'draft_reply' => $cleanReply,
                'status' => 'pending_decision',
            ]);

            // Mark linked Tier 2 proposal as executed if exists
            $replyProposal = AgentActionProposal::query()
                ->where('proposal_type', 'partnership_reply')
                ->where('status', AgentActionProposal::STATUS_PENDING_APPROVAL)
                ->where('payload->inquiry_code', $locked->inquiry_code)
                ->first();

            if ($replyProposal) {
                $replyProposal->update([
                    'status' => AgentActionProposal::STATUS_EXECUTED,
                    'edited_payload' => array_merge($replyProposal->payload ?? [], ['draft_message' => $cleanReply]),
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                    'executed_at' => now(),
                ]);
            }

            // Ensure Tier 3 final decision proposal exists for Owner
            $hasDecisionProposal = AgentActionProposal::query()
                ->where('proposal_type', 'partnership_decision')
                ->where('status', AgentActionProposal::STATUS_PENDING_APPROVAL)
                ->where('payload->inquiry_code', $locked->inquiry_code)
                ->exists();

            if (! $hasDecisionProposal) {
                AgentActionProposal::create([
                    'proposal_code' => 'PRP-'.now()->format('Ym').'-'.strtoupper(Str::random(4)),
                    'proposal_type' => 'partnership_decision',
                    'tier' => 3,
                    'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
                    'title' => "Keputusan Final Kemitraan: {$locked->organization_name}",
                    'summary' => "Klarifikasi telah dikirim oleh {$actor->name}. Menunggu persetujuan akhir Owner untuk {$locked->event_title}.",
                    'payload' => [
                        'inquiry_code' => $locked->inquiry_code,
                        'event_title' => $locked->event_title,
                        'requested_date' => $locked->requested_date?->toDateString(),
                        'guests_estimate' => $locked->guests_estimate,
                        'fit_score' => $locked->fit_score,
                    ],
                    'confidence_level' => 'high_confidence',
                    'is_escalated_by_gate' => false,
                    'ai_proposal_ref' => 'ai-partner-decision-'.$locked->id,
                    'latency_ms' => 50,
                ]);
            }

            AgentAuditLog::create([
                'tool_name' => 'partnership_clarification_reply',
                'actor_type' => 'user',
                'actor_id' => $actor->id,
                'tier' => 2,
                'input_summary' => ['inquiry_code' => $locked->inquiry_code],
                'output_summary' => ['status' => 'pending_decision'],
                'status' => 'success',
                'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Tier 3 action (Owner ONLY): Final approve (with optional room lock) or reject with reason.
     */
    public function decideFinal(
        PartnershipInquiry $inquiry,
        User $actor,
        string $decision,
        ?int $tableId = null,
        ?Carbon $startTime = null,
        ?Carbon $endTime = null,
        ?string $rejectionReason = null,
    ): PartnershipInquiry {
        $startedAt = microtime(true);

        return DB::transaction(function () use (
            $inquiry,
            $actor,
            $decision,
            $tableId,
            $startTime,
            $endTime,
            $rejectionReason,
            $startedAt,
        ): PartnershipInquiry {
            $locked = PartnershipInquiry::query()->lockForUpdate()->findOrFail($inquiry->id);

            if ($decision === 'reject') {
                $reason = $this->sanitizeText((string) $rejectionReason, 1000);
                if ($reason === '') {
                    throw ValidationException::withMessages([
                        'rejection_reason' => 'Alasan penolakan wajib diisi.',
                    ]);
                }

                $locked->update([
                    'status' => 'rejected',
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
                    'output_summary' => ['status' => 'rejected', 'rejection_reason' => $reason],
                    'status' => 'success',
                    'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                    'created_at' => now(),
                ]);

                return $locked->fresh();
            }

            // Approve & optionally lock room schedule
            $lockedBookingCode = null;
            if ($tableId !== null && $startTime !== null && $endTime !== null) {
                $table = CafeTable::query()->whereKey($tableId)->lockForUpdate()->firstOrFail();

                $hasConflict = Reservation::query()
                    ->where('table_id', $table->id)
                    ->whereIn('status', ['pending_approval', 'confirmed'])
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime)
                    ->lockForUpdate()
                    ->exists();

                if ($hasConflict) {
                    throw ValidationException::withMessages([
                        'table_id' => "Ruang {$table->code} ({$table->name}) sudah terisi pada jam tersebut. Pilih ruang atau jam lain.",
                    ]);
                }

                $lockedBookingCode = 'RSV-'.strtoupper(Str::random(6));
                Reservation::create([
                    'booking_code' => $lockedBookingCode,
                    'customer_name' => "{$locked->organization_name} ({$locked->contact_name})",
                    'contact' => $locked->contact_phone,
                    'table_id' => $table->id,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'party_size' => max(1, (int) ($locked->guests_estimate ?? 10)),
                    'status' => 'confirmed',
                    'tier' => 3,
                    'is_vip' => true,
                    'notes' => "Kunci ruang acara kemitraan {$locked->inquiry_code}: {$locked->event_title}",
                ]);
            }

            $locked->update([
                'status' => 'approved',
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
                    'status' => 'approved',
                    'locked_booking_code' => $lockedBookingCode,
                ],
                'status' => 'success',
                'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                'created_at' => now(),
            ]);

            return $locked->fresh();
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
}
