<?php

namespace App\Services;

use App\Contracts\AiServiceInterface;
use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\AgentMemory;
use App\Models\BusinessRule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProposalDecisionService
{
    public function __construct(
        private readonly AiServiceInterface $aiService,
    ) {}

    /**
     * Trigger proactive operational scan via AiServiceInterface and persist new proposals.
     *
     * @return array{created_count: int, skipped_count: int, ai_connected: bool, message: string, execution_ms: int}
     */
    public function scanProactiveOps(User $actor): array
    {
        $startedAt = microtime(true);

        try {
            $result = $this->aiService->runProactiveOpsCheck([
                'triggered_by_user_id' => $actor->id,
                'triggered_by_role' => $actor->role,
            ]);
        } catch (Throwable $e) {
            $executionMs = (int) round((microtime(true) - $startedAt) * 1000);

            $this->recordAuditLog(
                toolName: 'proactive_ops_scanner',
                actorType: 'agent',
                actorId: $actor->id,
                tier: 1,
                inputSummary: ['triggered_by' => $actor->email],
                outputSummary: ['error' => $e->getMessage()],
                status: 'failed',
                executionMs: $executionMs,
            );

            return [
                'created_count' => 0,
                'skipped_count' => 0,
                'ai_connected' => false,
                'message' => 'Layanan AI sedang tidak terhubung sehingga pemindaian proaktif belum dapat dijalankan. Data antrean saat ini tetap aman.',
                'execution_ms' => $executionMs,
            ];
        }

        $aiConnected = (bool) ($result['ai_connected'] ?? false);
        $rawProposals = is_array($result['proposals'] ?? null) ? $result['proposals'] : [];

        $createdCount = 0;
        $skippedCount = 0;

        DB::transaction(function () use ($rawProposals, &$createdCount, &$skippedCount, $result): void {
            foreach ($rawProposals as $item) {
                $aiRef = (string) ($item['ai_proposal_ref'] ?? '');
                if ($aiRef !== '' && AgentActionProposal::query()
                    ->where('ai_proposal_ref', $aiRef)
                    ->where('status', AgentActionProposal::STATUS_PENDING_APPROVAL)
                    ->exists()) {
                    $skippedCount++;

                    continue;
                }

                $tier = (int) ($item['tier'] ?? 2);
                $isEscalated = (bool) ($item['is_escalated_by_gate'] ?? false);
                $confidence = (string) ($item['confidence_level'] ?? 'high_confidence');
                $proposalType = (string) ($item['proposal_type'] ?? 'promo');

                // Reliability Gate & Tier 3 Hard-Gate enforcement
                if ($confidence === 'low_confidence') {
                    $isEscalated = true;
                    $tier = min(3, max($tier, 2) + ($tier < 3 ? 1 : 0));
                }
                if (in_array($proposalType, ['po', 'partnership_decision'], true)) {
                    $tier = 3;
                }

                AgentActionProposal::create([
                    'proposal_code' => $this->generateProposalCode(),
                    'proposal_type' => $proposalType,
                    'tier' => $tier,
                    'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
                    'title' => (string) ($item['title'] ?? 'Usulan Operasional Agen'),
                    'summary' => $item['summary'] ?? null,
                    'payload' => is_array($item['payload'] ?? null) ? $item['payload'] : [],
                    'confidence_level' => $confidence,
                    'is_escalated_by_gate' => $isEscalated,
                    'ai_proposal_ref' => $aiRef !== '' ? $aiRef : null,
                    'latency_ms' => (int) ($result['latency_ms'] ?? 150),
                ]);

                $createdCount++;
            }
        });

        $executionMs = (int) round((microtime(true) - $startedAt) * 1000);
        if ($executionMs === 0 && isset($result['latency_ms'])) {
            $executionMs = (int) $result['latency_ms'];
        }

        $this->recordAuditLog(
            toolName: 'proactive_ops_scanner',
            actorType: 'agent',
            actorId: $actor->id,
            tier: 1,
            inputSummary: [
                'triggered_by' => $actor->email,
                'checked_ingredients' => $result['checked_ingredients'] ?? null,
            ],
            outputSummary: [
                'below_rop_count' => $result['below_rop_count'] ?? 0,
                'created_proposals' => $createdCount,
                'skipped_duplicates' => $skippedCount,
                'ai_connected' => $aiConnected,
            ],
            status: $aiConnected ? 'success' : 'failed',
            executionMs: $executionMs,
        );

        $message = $createdCount > 0
            ? "Pemindaian selesai: {$createdCount} usulan baru ditambahkan ke antrean persetujuan."
            : ($aiConnected
                ? 'Pemindaian selesai: seluruh usulan aktif sudah berada di antrean persetujuan.'
                : 'Layanan AI sedang tidak terhubung.');

        return [
            'created_count' => $createdCount,
            'skipped_count' => $skippedCount,
            'ai_connected' => $aiConnected,
            'message' => $message,
            'execution_ms' => $executionMs,
        ];
    }

    /**
     * Approve a pending proposal after re-validating business rules.
     *
     * @return array{proposal: AgentActionProposal, ai_resumed: bool, warning: ?string}
     */
    public function approve(AgentActionProposal $proposal, User $actor): array
    {
        $startedAt = microtime(true);

        $blockedAuditPayload = null;

        try {
            $lockedProposal = DB::transaction(function () use ($proposal, $actor, $startedAt, &$blockedAuditPayload): AgentActionProposal {
                $locked = AgentActionProposal::query()->lockForUpdate()->findOrFail($proposal->id);
                $this->ensurePending($locked);

                $effectivePayload = is_array($locked->edited_payload) ? $locked->edited_payload : (is_array($locked->payload) ? $locked->payload : []);
                $this->validateBusinessGuardrails($locked, $effectivePayload, $blockedAuditPayload);

                $locked->update([
                    'status' => AgentActionProposal::STATUS_EXECUTED,
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                    'executed_at' => now(),
                ]);

                return $locked->fresh(['decider']);
            });
        } catch (ValidationException $e) {
            if ($blockedAuditPayload !== null) {
                $this->recordAuditLog(
                    toolName: 'proposal_decision_approve',
                    actorType: 'user',
                    actorId: $actor->id,
                    tier: $proposal->tier,
                    inputSummary: $blockedAuditPayload['input'],
                    outputSummary: $blockedAuditPayload['output'],
                    status: 'blocked',
                    executionMs: max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                );
            }

            throw $e;
        }

        [$aiResumed, $warning] = $this->resumeAiSafely(
            $lockedProposal,
            'approve',
            null,
            null,
            $actor->id
        );

        $executionMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));
        $this->recordAuditLog(
            toolName: 'proposal_decision_approve',
            actorType: 'user',
            actorId: $actor->id,
            tier: $lockedProposal->tier,
            inputSummary: [
                'proposal_code' => $lockedProposal->proposal_code,
                'proposal_type' => $lockedProposal->proposal_type,
            ],
            outputSummary: [
                'status' => $lockedProposal->status,
                'ai_resumed' => $aiResumed,
            ],
            status: 'success',
            executionMs: $executionMs,
        );

        return [
            'proposal' => $lockedProposal,
            'ai_resumed' => $aiResumed,
            'warning' => $warning,
        ];
    }

    /**
     * Edit proposal payload, re-validate business rules server-side, and approve.
     *
     * @param  array<string, mixed>  $input
     * @return array{proposal: AgentActionProposal, ai_resumed: bool, warning: ?string}
     */
    public function editAndApprove(AgentActionProposal $proposal, User $actor, array $input): array
    {
        $startedAt = microtime(true);

        $blockedAuditPayload = null;

        try {
            $lockedProposal = DB::transaction(function () use ($proposal, $actor, $input, &$blockedAuditPayload): AgentActionProposal {
                $locked = AgentActionProposal::query()->lockForUpdate()->findOrFail($proposal->id);
                $this->ensurePending($locked);

                $editedPayload = $this->buildEditedPayload($locked, $input);
                $this->validateBusinessGuardrails($locked, $editedPayload, $blockedAuditPayload);

                $locked->update([
                    'edited_payload' => $editedPayload,
                    'status' => AgentActionProposal::STATUS_EXECUTED,
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                    'executed_at' => now(),
                ]);

                return $locked->fresh(['decider']);
            });
        } catch (ValidationException $e) {
            if ($blockedAuditPayload !== null) {
                $this->recordAuditLog(
                    toolName: 'proposal_decision_edit_approve',
                    actorType: 'user',
                    actorId: $actor->id,
                    tier: $proposal->tier,
                    inputSummary: $blockedAuditPayload['input'],
                    outputSummary: $blockedAuditPayload['output'],
                    status: 'blocked',
                    executionMs: max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                );
            }

            throw $e;
        }

        [$aiResumed, $warning] = $this->resumeAiSafely(
            $lockedProposal,
            'edit',
            $lockedProposal->edited_payload,
            null,
            $actor->id
        );

        $executionMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));
        $this->recordAuditLog(
            toolName: 'proposal_decision_edit_approve',
            actorType: 'user',
            actorId: $actor->id,
            tier: $lockedProposal->tier,
            inputSummary: [
                'proposal_code' => $lockedProposal->proposal_code,
                'proposal_type' => $lockedProposal->proposal_type,
                'edited_payload' => $lockedProposal->edited_payload,
            ],
            outputSummary: [
                'status' => $lockedProposal->status,
                'ai_resumed' => $aiResumed,
            ],
            status: 'success',
            executionMs: $executionMs,
        );

        return [
            'proposal' => $lockedProposal,
            'ai_resumed' => $aiResumed,
            'warning' => $warning,
        ];
    }

    /**
     * Reject a pending proposal, store rejection_reason to agent_memories, and notify AI service.
     *
     * @return array{proposal: AgentActionProposal, ai_resumed: bool, warning: ?string}
     */
    public function reject(AgentActionProposal $proposal, User $actor, string $rejectionReason): array
    {
        $startedAt = microtime(true);

        $lockedProposal = DB::transaction(function () use ($proposal, $actor, $rejectionReason): AgentActionProposal {
            $locked = AgentActionProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            $this->ensurePending($locked);

            $locked->update([
                'status' => AgentActionProposal::STATUS_REJECTED,
                'rejection_reason' => $rejectionReason,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);

            AgentMemory::create([
                'category' => 'rejection_reason',
                'reference_type' => 'agent_action_proposal',
                'reference_id' => $locked->id,
                'content' => $rejectionReason,
                'metadata' => [
                    'proposal_code' => $locked->proposal_code,
                    'proposal_type' => $locked->proposal_type,
                    'tier' => $locked->tier,
                ],
                'created_by' => $actor->id,
            ]);

            return $locked->fresh(['decider']);
        });

        [$aiResumed, $warning] = $this->resumeAiSafely(
            $lockedProposal,
            'reject',
            null,
            $rejectionReason,
            $actor->id
        );

        $executionMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));
        $this->recordAuditLog(
            toolName: 'proposal_decision_reject',
            actorType: 'user',
            actorId: $actor->id,
            tier: $lockedProposal->tier,
            inputSummary: [
                'proposal_code' => $lockedProposal->proposal_code,
                'rejection_reason' => $rejectionReason,
            ],
            outputSummary: [
                'status' => $lockedProposal->status,
                'memory_saved' => true,
                'ai_resumed' => $aiResumed,
            ],
            status: 'success',
            executionMs: $executionMs,
        );

        return [
            'proposal' => $lockedProposal,
            'ai_resumed' => $aiResumed,
            'warning' => $warning,
        ];
    }

    private function ensurePending(AgentActionProposal $proposal): void
    {
        if ($proposal->status !== AgentActionProposal::STATUS_PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'proposal' => "Usulan {$proposal->proposal_code} sudah diproses dengan status '{$proposal->status}'.",
            ]);
        }
    }

    /**
     * Build sanitized edited_payload from validated request input.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function buildEditedPayload(AgentActionProposal $proposal, array $input): array
    {
        $base = is_array($proposal->payload) ? $proposal->payload : [];

        if ($proposal->proposal_type === 'po') {
            $items = is_array($base['items'] ?? null) ? $base['items'] : [];
            $quantities = is_array($input['quantities'] ?? null) ? $input['quantities'] : [];
            $updatedItems = [];
            $totalIdr = 0;

            foreach ($items as $idx => $item) {
                $qty = isset($quantities[$idx]) ? (int) $quantities[$idx] : (int) ($item['quantity'] ?? 0);
                $unitCost = (int) ($item['unit_cost_idr'] ?? 0);
                $subtotal = $qty * $unitCost;

                $updatedItems[] = array_merge($item, [
                    'quantity' => $qty,
                    'subtotal_idr' => $subtotal,
                ]);
                $totalIdr += $subtotal;
            }

            $base['items'] = $updatedItems;
            $base['total_idr'] = $totalIdr;
            if (! empty($input['notes'])) {
                $base['edit_notes'] = (string) $input['notes'];
            }

            return $base;
        }

        if ($proposal->proposal_type === 'promo') {
            if (isset($input['bundle_price_idr'])) {
                $base['bundle_price_idr'] = (int) $input['bundle_price_idr'];
            }
            if (isset($input['estimated_margin_pct'])) {
                $base['estimated_margin_pct'] = round((float) $input['estimated_margin_pct'], 2);
            }
            if (isset($input['discount_pct'])) {
                $base['discount_pct'] = round((float) $input['discount_pct'], 2);
            }
            if (! empty($input['notes'])) {
                $base['edit_notes'] = (string) $input['notes'];
            }

            return $base;
        }

        if (! empty($input['draft_message'])) {
            $base['draft_message'] = (string) $input['draft_message'];
        }
        if (! empty($input['notes'])) {
            $base['edit_notes'] = (string) $input['notes'];
        }

        return $base;
    }

    /**
     * Enforce business rules (`plafon_po_idr` / `min_promo_margin_pct`) server-side.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $blockedAuditPayload
     */
    private function validateBusinessGuardrails(
        AgentActionProposal $proposal,
        array $payload,
        ?array &$blockedAuditPayload = null
    ): void {
        if ($proposal->proposal_type === 'po') {
            $plafon = (int) (BusinessRule::where('key', 'plafon_po_idr')->value('value')['amount'] ?? 15000000);
            $totalIdr = (int) ($payload['total_idr'] ?? 0);

            if ($totalIdr <= 0) {
                throw ValidationException::withMessages([
                    'quantities' => 'Total nilai PO harus lebih besar dari Rp 0.',
                ]);
            }

            if ($totalIdr > $plafon) {
                $blockedAuditPayload = [
                    'input' => [
                        'proposal_code' => $proposal->proposal_code,
                        'total_idr' => $totalIdr,
                        'plafon_po_idr' => $plafon,
                    ],
                    'output' => ['blocked_reason' => 'Melebihi plafon_po_idr'],
                ];

                throw ValidationException::withMessages([
                    'plafon_po_idr' => 'Total PO (Rp '.number_format($totalIdr, 0, ',', '.').') melebihi batas plafon_po_idr (Rp '.number_format($plafon, 0, ',', '.').'). Sesuaikan kuantitas atau ubah aturan bisnis terlebih dahulu.',
                ]);
            }
        }

        if ($proposal->proposal_type === 'promo') {
            $minMargin = (float) (BusinessRule::where('key', 'min_promo_margin_pct')->value('value')['percentage'] ?? 35.0);
            $margin = (float) ($payload['estimated_margin_pct'] ?? 0.0);

            if ($margin < $minMargin) {
                $blockedAuditPayload = [
                    'input' => [
                        'proposal_code' => $proposal->proposal_code,
                        'estimated_margin_pct' => $margin,
                        'min_promo_margin_pct' => $minMargin,
                    ],
                    'output' => ['blocked_reason' => 'Di bawah min_promo_margin_pct'],
                ];

                throw ValidationException::withMessages([
                    'min_promo_margin_pct' => "Estimasi margin promo ({$margin}%) berada di bawah batas minimum guardrail ({$minMargin}%).",
                ]);
            }
        }
    }

    /**
     * Call AiServiceInterface::resumeProposalDecision with graceful degradation.
     *
     * @param  array<string, mixed>|null  $editedPayload
     * @return array{0: bool, 1: ?string}
     */
    private function resumeAiSafely(
        AgentActionProposal $proposal,
        string $decision,
        ?array $editedPayload,
        ?string $rejectionReason,
        int $userId
    ): array {
        $ref = $proposal->ai_proposal_ref ?: $proposal->proposal_code;

        try {
            $res = $this->aiService->resumeProposalDecision(
                $ref,
                $decision,
                $editedPayload,
                $rejectionReason,
                $userId
            );

            $connected = (bool) ($res['ai_connected'] ?? false);

            return [
                $connected,
                $connected ? null : 'Keputusan tersimpan di database lokal, namun layanan AI sedang offline sehingga sinkronisasi tertunda.',
            ];
        } catch (Throwable) {
            return [
                false,
                'Keputusan tersimpan di database lokal, namun layanan AI sedang tidak dapat dihubungi.',
            ];
        }
    }

    private function recordAuditLog(
        string $toolName,
        string $actorType,
        ?int $actorId,
        int $tier,
        array $inputSummary,
        array $outputSummary,
        string $status,
        int $executionMs,
    ): void {
        AgentAuditLog::create([
            'tool_name' => $toolName,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'tier' => $tier,
            'input_summary' => $inputSummary,
            'output_summary' => $outputSummary,
            'status' => $status,
            'execution_ms' => $executionMs,
            'created_at' => now(),
        ]);
    }

    private function generateProposalCode(): string
    {
        return 'PRP-'.now()->format('Ym').'-'.strtoupper(Str::random(5));
    }
}
