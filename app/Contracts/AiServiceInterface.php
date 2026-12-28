<?php

namespace App\Contracts;

interface AiServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function healthCheck(): array;

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function recommendMenu(string $sessionId, string $prompt, array $context = []): array;

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function handleBookingChat(string $sessionId, string $message, array $context = []): array;

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function handlePartnershipChat(string $sessionId, string $message, array $context = []): array;

    /**
     * @param  array<string, mixed>  $inquiryPayload
     * @return array<string, mixed>
     */
    public function evaluatePartnershipInquiry(int $inquiryId, array $inquiryPayload): array;

    /**
     * @param  array<int, int>|null  $ingredientIds
     * @return array<string, mixed>
     */
    public function runNhitsForecast(int $horizonDays = 30, ?array $ingredientIds = null, ?int $triggeredBy = null): array;

    /**
     * @return array<string, mixed>
     */
    public function evaluateSupplyChainAlerts(?int $forecastRunId = null, ?int $triggeredBy = null): array;

    /**
     * @return array<string, mixed>
     */
    public function dispatchSupplierPo(int $orderId, ?int $ownerId = null, ?string $note = null): array;

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function composeSupplierConfirmedOwnerMessage(int $orderId, ?string $supplierNote = null, array $context = []): array;

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function executeOwnerCommand(int $ownerId, string $command, array $context = []): array;

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function executeManagerChat(int $managerId, string $message, array $context = []): array;

    /**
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
}
