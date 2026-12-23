<?php

namespace App\Services\AI;

use App\Contracts\AiServiceInterface;
use App\Models\BusinessRule;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\MenuItem;

class MockAiService implements AiServiceInterface
{
    public function triggerForecast(int $horizonDays = 14, ?array $ingredientIds = null): array
    {
        $run = ForecastRun::with('results')->latest('run_at')->first();

        return [
            'ai_connected' => true,
            'driver' => 'mock',
            'fallback_used' => false,
            'run_code' => $run?->run_code ?? 'FCR-MOCK-'.now()->format('Ymd'),
            'horizon_days' => $horizonDays,
            'model_used' => 'Mock N-HiTS + LightGBM Quantile Ensemble',
            'wape' => $run?->wape ?? 0.1140,
            'mae' => $run?->mae ?? 185400.0,
            'confidence_status' => $run?->confidence_status ?? 'high_confidence',
            'results_count' => $run?->results->count() ?? 0,
            'latency_ms' => 120,
        ];
    }

    public function fetchLatestForecast(?string $runCode = null): array
    {
        $query = ForecastRun::with('results');
        $run = $runCode
            ? $query->where('run_code', $runCode)->first()
            : $query->latest('run_at')->first();

        return [
            'ai_connected' => true,
            'driver' => 'mock',
            'fallback_used' => false,
            'forecast_run' => $run?->toArray(),
            'latency_ms' => 45,
        ];
    }

    public function runProactiveOpsCheck(array $context = []): array
    {
        $belowRop = Ingredient::with('preferredSupplier')
            ->whereColumn('current_stock', '<', 'reorder_point')
            ->get();

        $minMargin = (float) (BusinessRule::where('key', 'min_promo_margin_pct')->value('value')['percentage'] ?? 35.0);
        $proposals = [];

        foreach ($belowRop as $ingredient) {
            $isLowConfidence = $ingredient->sku === 'ING-VNL-07';
            $suggestedQty = max(1000, (int) ceil(((float) $ingredient->reorder_point * 2) - (float) $ingredient->current_stock));
            $subtotal = $suggestedQty * (int) $ingredient->unit_cost_idr;

            $proposals[] = [
                'ai_proposal_ref' => 'ai-mock-po-'.strtolower($ingredient->sku),
                'proposal_type' => 'po',
                'tier' => 3, // PO is always Tier 3; low_confidence also triggers Reliability Gate
                'confidence_level' => $isLowConfidence ? 'low_confidence' : 'high_confidence',
                'is_escalated_by_gate' => $isLowConfidence,
                'title' => "Penerbitan PO {$ingredient->name}",
                'summary' => "Stok saat ini ({$ingredient->current_stock} {$ingredient->unit}) di bawah ROP ({$ingredient->reorder_point} {$ingredient->unit}).",
                'payload' => [
                    'supplier_id' => $ingredient->preferred_supplier_id,
                    'supplier_name' => $ingredient->preferredSupplier?->name,
                    'items' => [
                        [
                            'ingredient_sku' => $ingredient->sku,
                            'ingredient_name' => $ingredient->name,
                            'quantity' => $suggestedQty,
                            'unit' => $ingredient->unit,
                            'unit_cost_idr' => $ingredient->unit_cost_idr,
                            'subtotal_idr' => $subtotal,
                        ],
                    ],
                    'total_idr' => $subtotal,
                ],
            ];
        }

        $pastry = MenuItem::where('category', 'pastry')->first();
        if ($pastry && (float) $pastry->margin_pct >= $minMargin) {
            $proposals[] = [
                'ai_proposal_ref' => 'ai-mock-promo-'.now()->format('Ymd'),
                'proposal_type' => 'promo',
                'tier' => 2,
                'confidence_level' => 'high_confidence',
                'is_escalated_by_gate' => false,
                'title' => "Draf Promo Bundling {$pastry->name}",
                'summary' => "Rekomendasi bundling untuk mempercepat perputaran stok perishable dengan margin di atas {$minMargin}%.",
                'payload' => [
                    'menu_sku' => $pastry->sku,
                    'estimated_margin_pct' => (float) $pastry->margin_pct,
                    'discount_pct' => 15,
                ],
            ];
        }

        return [
            'ai_connected' => true,
            'driver' => 'mock',
            'fallback_used' => false,
            'checked_ingredients' => Ingredient::count(),
            'below_rop_count' => $belowRop->count(),
            'proposals' => $proposals,
            'latency_ms' => 185,
        ];
    }

    public function evaluatePartnershipInquiry(int $inquiryId, array $inquiryPayload): array
    {
        $guests = (int) ($inquiryPayload['guests_estimate'] ?? 20);
        $budget = (int) ($inquiryPayload['budget_idr'] ?? 1500000);
        $org = (string) ($inquiryPayload['organization_name'] ?? 'Mitra');

        $fitScore = min(98.0, round(65.0 + ($guests >= 10 && $guests <= 40 ? 20.0 : 10.0) + ($budget >= 1000000 ? 10.0 : 4.0), 2));

        return [
            'ai_connected' => true,
            'driver' => 'mock',
            'fallback_used' => false,
            'inquiry_id' => $inquiryId,
            'ai_proposal_ref' => "ai-mock-partner-{$inquiryId}",
            'fit_score' => $fitScore,
            'extracted_params' => [
                'guests_estimate' => $guests,
                'budget_idr' => $budget,
                'recommended_area' => $guests > 10 ? 'MC-02 (Meeting Corner VIP)' : 'MC-01 (Meeting Corner A)',
                'catering_needed' => true,
            ],
            'draft_reply' => "Halo tim {$org}, terima kasih telah menghubungi BRISE Coffee Shop Jember. Untuk rencana acara {$guests} orang, ruang kami tersedia sesuai estimasi anggaran Rp ".number_format($budget, 0, ',', '.').'. Mohon konfirmasi kebutuhan audio-visual dan pilihan paket kopi.',
            'recommended_tier' => 2,
            'latency_ms' => 160,
        ];
    }

    public function handleReservationChatTurn(string $sessionId, string $message, array $context = []): array
    {
        $partySize = (int) ($context['party_size'] ?? 4);
        $isVip = (bool) ($context['is_vip'] ?? false);

        $tier = 1;
        $status = 'confirmed';
        if ($isVip || $partySize > 15) {
            $tier = 2;
            $status = 'pending_approval';
        } elseif ($partySize >= 7) {
            $tier = 2;
            $status = 'pending_approval';
        }

        return [
            'ai_connected' => true,
            'driver' => 'mock',
            'fallback_used' => false,
            'session_id' => $sessionId,
            'reply_text' => $tier === 1
                ? "Baik, meja untuk {$partySize} orang tersedia dan langsung kami proses konfirmasi otomatis (Tingkat 1)."
                : "Permintaan reservasi untuk {$partySize} orang telah kami teruskan ke Store Manager untuk konfirmasi cepat (Tingkat 2).",
            'intent' => 'create_reservation',
            'extracted_slots' => [
                'party_size' => $partySize,
                'is_vip' => $isVip,
                'recommended_tier' => $tier,
                'recommended_status' => $status,
            ],
            'latency_ms' => 110,
        ];
    }

    public function resumeProposalDecision(
        string $aiProposalRef,
        string $decision,
        ?array $editedPayload = null,
        ?string $rejectionReason = null,
        ?int $decidedByUserId = null,
    ): array {
        return [
            'ai_connected' => true,
            'driver' => 'mock',
            'fallback_used' => false,
            'ai_proposal_ref' => $aiProposalRef,
            'decision' => $decision,
            'resumed_status' => $decision === 'reject' ? 'rejected' : 'executed',
            'memory_recorded' => $decision === 'reject' && filled($rejectionReason),
            'decided_by' => $decidedByUserId,
            'edited_payload' => $editedPayload,
            'latency_ms' => 95,
        ];
    }

    public function healthCheck(): array
    {
        return [
            'ai_connected' => true,
            'driver' => 'mock',
            'status' => 'healthy',
            'message' => 'MockAiService aktif (mode deterministik lokal).',
            'latency_ms' => 1,
        ];
    }
}
