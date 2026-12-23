<?php

namespace App\Contracts;

interface AiServiceInterface
{
    /**
     * Trigger a new demand & revenue forecast run on the AI service.
     *
     * @param  array<int, int>|null  $ingredientIds
     * @return array<string, mixed>
     */
    public function triggerForecast(int $horizonDays = 14, ?array $ingredientIds = null): array;

    /**
     * Fetch the latest forecast run and quantile results.
     *
     * @return array<string, mixed>
     */
    public function fetchLatestForecast(?string $runCode = null): array;

    /**
     * Run proactive operational check (inventory ROP, perishable risk, promo & PO proposals).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function runProactiveOpsCheck(array $context = []): array;

    /**
     * Evaluate a partnership inquiry: extract parameters, compute fit score, and draft reply/decision.
     *
     * @param  array<string, mixed>  $inquiryPayload
     * @return array<string, mixed>
     */
    public function evaluatePartnershipInquiry(int $inquiryId, array $inquiryPayload): array;

    /**
     * Process a single conversational turn for the public/staff reservation assistant.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function handleReservationChatTurn(string $sessionId, string $message, array $context = []): array;

    /**
     * Resume an interrupted AI proposal workflow after human approval, edit, or rejection.
     *
     * @param  'approve'|'edit'|'reject'  $decision
     * @param  array<string, mixed>|null  $editedPayload
     * @return array<string, mixed>
     */
    public function resumeProposalDecision(
        string $aiProposalRef,
        string $decision,
        ?array $editedPayload = null,
        ?string $rejectionReason = null,
        ?int $decidedByUserId = null,
    ): array;

    /**
     * Check AI service availability and driver status.
     *
     * @return array<string, mixed>
     */
    public function healthCheck(): array;
}
