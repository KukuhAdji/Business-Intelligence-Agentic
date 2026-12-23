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

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.ai.base_url', 'http://127.0.0.1:8001'), '/');
        $this->token = (string) config('services.ai.token', '');
        $this->timeoutSeconds = max(3, min(10, (int) config('services.ai.timeout', 8)));
    }

    public function triggerForecast(int $horizonDays = 14, ?array $ingredientIds = null): array
    {
        return $this->post('/api/v1/forecast/trigger', [
            'horizon_days' => $horizonDays,
            'ingredient_ids' => $ingredientIds,
        ], function (): array {
            $latest = ForecastRun::latest('run_at')->first();

            return [
                'run_code' => $latest?->run_code,
                'horizon_days' => $latest?->horizon_days ?? 14,
                'model_used' => $latest?->model_used,
                'wape' => $latest?->wape,
                'mae' => $latest?->mae,
                'confidence_status' => $latest?->confidence_status ?? 'low_confidence',
            ];
        });
    }

    public function fetchLatestForecast(?string $runCode = null): array
    {
        return $this->get('/api/v1/forecast/latest', array_filter([
            'run_code' => $runCode,
        ]), function () use ($runCode): array {
            $query = ForecastRun::with('results');
            $run = $runCode
                ? $query->where('run_code', $runCode)->first()
                : $query->latest('run_at')->first();

            return [
                'forecast_run' => $run?->toArray(),
            ];
        });
    }

    public function runProactiveOpsCheck(array $context = []): array
    {
        return $this->post('/api/v1/ops/proactive-check', $context, fn (): array => [
            'proposals' => [],
            'checked_ingredients' => 0,
            'below_rop_count' => 0,
        ]);
    }

    public function evaluatePartnershipInquiry(int $inquiryId, array $inquiryPayload): array
    {
        return $this->post('/api/v1/partnerships/evaluate', [
            'inquiry_id' => $inquiryId,
            'inquiry' => $inquiryPayload,
        ], fn (): array => [
            'inquiry_id' => $inquiryId,
            'fit_score' => null,
            'extracted_params' => null,
            'draft_reply' => null,
            'recommended_tier' => 2,
        ]);
    }

    public function handleReservationChatTurn(string $sessionId, string $message, array $context = []): array
    {
        return $this->post('/api/v1/reservations/chat-turn', [
            'session_id' => $sessionId,
            'message' => $message,
            'context' => $context,
        ], fn () => [
            'session_id' => $sessionId,
            'reply_text' => 'Asisten AI sedang tidak terhubung. Silakan isi form reservasi langsung agar tim kami segera memprosesnya.',
            'intent' => 'fallback_manual_form',
            'extracted_slots' => [],
        ]);
    }

    public function resumeProposalDecision(
        string $aiProposalRef,
        string $decision,
        ?array $editedPayload = null,
        ?string $rejectionReason = null,
        ?int $decidedByUserId = null,
    ): array {
        return $this->post('/api/v1/proposals/resume', [
            'ai_proposal_ref' => $aiProposalRef,
            'decision' => $decision,
            'edited_payload' => $editedPayload,
            'rejection_reason' => $rejectionReason,
            'decided_by_user_id' => $decidedByUserId,
        ], fn (): array => [
            'ai_proposal_ref' => $aiProposalRef,
            'decision' => $decision,
            'resumed_status' => 'queued_local_sync',
            'sync_pending' => true,
        ]);
    }

    public function healthCheck(): array
    {
        return $this->get('/api/v1/health', [], fn (): array => [
            'status' => 'offline',
            'message' => 'Layanan AI sedang tidak terhubung.',
        ]);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken($this->token)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeoutSeconds)
            ->connectTimeout(min(4, $this->timeoutSeconds));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  callable(): array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function post(string $endpoint, array $payload, callable $fallback): array
    {
        return $this->execute('post', $endpoint, $payload, $fallback);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  callable(): array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $query, callable $fallback): array
    {
        return $this->execute('get', $endpoint, $query, $fallback);
    }

    /**
     * @param  'get'|'post'  $method
     * @param  array<string, mixed>  $data
     * @param  callable(): array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function execute(string $method, string $endpoint, array $data, callable $fallback): array
    {
        $startedAt = microtime(true);

        try {
            $response = $method === 'post'
                ? $this->client()->post($endpoint, $data)
                : $this->client()->get($endpoint, $data);

            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            if ($response->successful()) {
                $body = $response->json();

                return array_merge(is_array($body) ? $body : [], [
                    'ai_connected' => true,
                    'driver' => 'http',
                    'fallback_used' => false,
                    'latency_ms' => $latencyMs,
                ]);
            }

            Log::warning('AI service returned non-success status', [
                'endpoint' => $endpoint,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return $this->buildFallbackResponse($fallback(), $response->status(), $latencyMs);
        } catch (ConnectionException $e) {
            Log::warning('AI service connection failed/timed out', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage(),
            ]);

            return $this->buildFallbackResponse($fallback(), 503, (int) round((microtime(true) - $startedAt) * 1000));
        } catch (Throwable $e) {
            Log::error('Unexpected error calling AI service', [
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
            'driver' => 'http',
            'fallback_used' => true,
            'upstream_status' => $httpStatus,
            'banner_message' => 'Layanan AI sedang tidak terhubung. Menampilkan data historis & peramalan terakhir dari database.',
            'latency_ms' => $latencyMs,
        ]);
    }
}
