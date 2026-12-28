<?php

namespace App\Services\AI;

use App\Contracts\AiServiceInterface;
use App\Models\ForecastRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class HttpAiService implements AiServiceInterface
{
    private readonly string $baseUrl;

    private readonly string $token;

    private readonly int $timeoutSeconds;

    private readonly int $commandTimeoutSeconds;

    private readonly int $forecastTimeoutSeconds;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.ai.base_url', 'http://127.0.0.1:8001'), '/');
        $this->token = (string) config('services.ai.token', '');
        $this->timeoutSeconds = max(3, min(60, (int) config('services.ai.timeout', 20)));
        $this->commandTimeoutSeconds = max(30, min(300, (int) config('services.ai.command_timeout', 100)));
        $this->forecastTimeoutSeconds = max(15, min(300, (int) config('services.ai.forecast_timeout', 120)));
    }

    public function healthCheck(): array
    {
        return $this->execute('get', '/api/v1/health', [], fn (): array => [
            'status' => 'offline',
            'message' => 'Layanan AI FastAPI belum dapat dijangkau.',
        ], timeoutOverride: 4);
    }

    public function recommendMenu(string $sessionId, string $prompt, array $context = []): array
    {
        return $this->execute('post', '/api/v1/concierge/menu-recommend', [
            'session_id' => $sessionId,
            'prompt' => $prompt,
            'context' => $context,
        ], fn (): array => [
            'session_id' => $sessionId,
            'reply_text' => 'Layanan Agentic AI FastAPI sedang tidak terhubung. Menampilkan kurasi dari katalog menu aktif BRISE.',
            'extracted_preferences' => [],
            'recommendations' => [],
            'tool_steps' => ['Koneksi FastAPI tidak tersedia, beralih ke pembacaan katalog database'],
        ]);
    }

    public function handleBookingChat(string $sessionId, string $message, array $context = []): array
    {
        return $this->execute('post', '/api/v1/concierge/booking-chat', [
            'session_id' => $sessionId,
            'message' => $message,
            'context' => $context,
        ], fn (): array => [
            'session_id' => $sessionId,
            'reply_text' => 'Layanan AI FastAPI sedang tidak terhubung. Anda tetap dapat mengecek dan mengunci meja menggunakan panel parameter di sisi kanan.',
            'intent' => 'manual_fallback',
            'extracted_slots' => [],
        ]);
    }

    public function handlePartnershipChat(string $sessionId, string $message, array $context = []): array
    {
        return $this->execute('post', '/api/v1/concierge/partnership-chat', [
            'session_id' => $sessionId,
            'message' => $message,
            'context' => $context,
        ], fn (): array => [
            'session_id' => $sessionId,
            'reply_text' => 'Asisten diskusi kerja sama sedang tidak terhubung. Silakan lengkapi formulir pengajuan dan unggah PDF proposal di panel kanan.',
            'extracted_params' => [],
        ]);
    }

    public function evaluatePartnershipInquiry(int $inquiryId, array $inquiryPayload): array
    {
        return $this->execute('post', '/api/v1/concierge/partnership', [
            'inquiry_id' => $inquiryId,
            'inquiry' => $inquiryPayload,
        ], fn (): array => [
            'inquiry_id' => $inquiryId,
            'fit_score' => null,
            'extracted_params' => [],
            'draft_reply' => null,
            'recommended_tier' => 2,
        ]);
    }

    public function runNhitsForecast(int $horizonDays = 30, ?array $ingredientIds = null, ?int $triggeredBy = null): array
    {
        return $this->execute('post', '/api/v1/forecasts/run-nhits', [
            'horizon_days' => $horizonDays,
            'ingredient_ids' => $ingredientIds,
            'triggered_by' => $triggeredBy,
        ], function (): array {
            $latest = ForecastRun::latest('run_at')->first();

            return [
                'forecast_run_id' => $latest?->id,
                'run_code' => $latest?->run_code,
                'horizon_days' => $latest?->horizon_days ?? 30,
                'model_used' => $latest?->model_used,
                'wape' => $latest?->wape,
                'mae' => $latest?->mae,
                'mape' => $latest?->mape,
                'confidence_status' => $latest?->confidence_status ?? 'low_confidence',
                'alerts_created' => 0,
                'orders_auto_dispatched' => 0,
            ];
        }, timeoutOverride: $this->forecastTimeoutSeconds);
    }

    public function evaluateSupplyChainAlerts(?int $forecastRunId = null, ?int $triggeredBy = null): array
    {
        return $this->execute('post', '/api/v1/supply-chain/evaluate-alerts', [
            'forecast_run_id' => $forecastRunId,
            'triggered_by' => $triggeredBy,
        ], fn (): array => [
            'alerts_created' => 0,
            'orders_created' => 0,
            'orders_auto_dispatched' => 0,
            'message' => 'Layanan AI FastAPI sedang tidak terhubung.',
        ]);
    }

    public function dispatchSupplierPo(int $orderId, ?int $ownerId = null, ?string $note = null): array
    {
        return $this->execute('post', "/api/v1/supply-chain/dispatch-po/{$orderId}", [
            'owner_id' => $ownerId,
            'note' => $note,
        ], fn (): array => [
            'order_id' => $orderId,
            'dispatched' => false,
            'email_sent' => false,
            'ai_generated' => false,
            'message' => 'Gagal menghubungi layanan FastAPI untuk menyusun dan mengirim email PO ke mitra pemasok.',
        ], timeoutOverride: 45);
    }

    public function composeSupplierConfirmedOwnerMessage(int $orderId, ?string $supplierNote = null, array $context = []): array
    {
        return $this->execute('post', '/api/v1/supply-chain/supplier-confirmed', array_merge($context, [
            'order_id' => $orderId,
            'supplier_note' => $supplierNote,
        ]), fn (): array => [
            'order_id' => $orderId,
            'ai_generated' => false,
            'title' => null,
            'message' => null,
        ], timeoutOverride: 20);
    }

    public function executeOwnerCommand(int $ownerId, string $command, array $context = []): array
    {
        return $this->execute('post', '/api/v1/owner/command', [
            'owner_id' => $ownerId,
            'command' => $command,
            'context' => $context,
        ], fn (): array => [
            'intent' => 'service_unavailable',
            'status' => 'failed',
            'tool_steps' => ['Menghubungi layanan Executive Command Agent FastAPI (gagal terhubung)'],
            'reply_text' => 'Layanan AI FastAPI sedang tidak terhubung sehingga perintah eksekutif belum dapat dieksekusi oleh agen. Periksa koneksi FastAPI lalu coba lagi.',
            'execution_result' => null,
        ], timeoutOverride: max($this->commandTimeoutSeconds, $this->timeoutSeconds));
    }

    public function executeManagerChat(int $managerId, string $message, array $context = []): array
    {
        return $this->execute('post', '/api/v1/manager/chat', [
            'manager_id' => $managerId,
            'message' => $message,
            'context' => $context,
        ], fn (): array => [
            'intent' => 'service_unavailable',
            'status' => 'failed',
            'tool_steps' => ['Menghubungi layanan Asisten Operasional AI FastAPI (gagal terhubung)'],
            'reply_text' => 'Layanan AI FastAPI sedang tidak terhubung sehingga pertanyaan belum dapat diproses oleh asisten. Periksa koneksi FastAPI lalu coba lagi.',
            'execution_result' => ['role_scope' => 'manager_read_only'],
        ], timeoutOverride: max($this->commandTimeoutSeconds, $this->timeoutSeconds));
    }

    public function resumeProposalDecision(
        string $aiProposalRef,
        string $decision,
        ?array $editedPayload = null,
        ?string $rejectionReason = null,
        ?int $decidedByUserId = null,
    ): array {
        return $this->execute('post', '/api/v1/proposals/resume', [
            'ai_proposal_ref' => $aiProposalRef,
            'decision' => $decision,
            'edited_payload' => $editedPayload,
            'rejection_reason' => $rejectionReason,
            'decided_by_user_id' => $decidedByUserId,
        ], fn (): array => [
            'ai_proposal_ref' => $aiProposalRef,
            'decision' => $decision,
            'resumed_status' => 'pending_sync',
            'sync_pending' => true,
        ]);
    }

    private function client(?int $timeoutOverride = null): PendingRequest
    {
        $timeout = $timeoutOverride ?? $this->timeoutSeconds;

        return Http::baseUrl($this->baseUrl)
            ->withToken($this->token)
            ->acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->connectTimeout(min(4, $timeout));
    }

    /**
     * @param  'get'|'post'  $method
     * @param  array<string, mixed>  $data
     * @param  callable(): array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function execute(
        string $method,
        string $endpoint,
        array $data,
        callable $fallback,
        ?int $timeoutOverride = null,
    ): array {
        $startedAt = microtime(true);

        try {
            $response = $method === 'post'
                ? $this->client($timeoutOverride)->post($endpoint, $data)
                : $this->client($timeoutOverride)->get($endpoint, $data);

            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            if ($response->successful()) {
                $body = $response->json();

                return array_merge(is_array($body) ? $body : [], [
                    'ai_connected' => true,
                    'fallback_used' => false,
                    'latency_ms' => $latencyMs,
                ]);
            }

            Log::warning('FastAPI AI service returned non-success status', [
                'endpoint' => $endpoint,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return $this->buildFallbackResponse($fallback(), $response->status(), $latencyMs);
        } catch (ConnectionException $e) {
            Log::warning('FastAPI AI service connection failed', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage(),
            ]);

            return $this->buildFallbackResponse($fallback(), 503, (int) round((microtime(true) - $startedAt) * 1000));
        } catch (Throwable $e) {
            Log::error('Unexpected error calling FastAPI AI service', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage(),
            ]);

            return $this->buildFallbackResponse($fallback(), 500, (int) round((microtime(true) - $startedAt) * 1000));
        }
    }

    /**
     * @param  array<string, mixed>  $fallbackData
     * @return array<string, mixed>
     */
    private function buildFallbackResponse(array $fallbackData, int $httpStatus, int $latencyMs): array
    {
        return array_merge($fallbackData, [
            'ai_connected' => false,
            'fallback_used' => true,
            'upstream_status' => $httpStatus,
            'banner_message' => 'Gangguan koneksi ke layanan AI FastAPI. Menampilkan data historis dan hasil peramalan terakhir dari Supabase PostgreSQL.',
            'latency_ms' => $latencyMs,
        ]);
    }
}
