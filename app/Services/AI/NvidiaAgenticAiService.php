<?php

namespace App\Services\AI;

use App\Contracts\AiServiceInterface;
use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\BusinessRule;
use App\Models\CafeTable;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use App\Models\SalesTransaction;
use App\Models\StockAlert;
use App\Models\SupplierOrder;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class NvidiaAgenticAiService implements AiServiceInterface
{
    private readonly string $baseUrl;

    private readonly string $apiKey;

    private readonly string $model;

    /** @var array<int, string> */
    private readonly array $fallbackModels;

    private readonly float $temperature;

    private readonly float $topP;

    private readonly int $maxTokens;

    private readonly int $contextWindow;

    private readonly int $compactThresholdPct;

    private readonly bool $enableThinking;

    private readonly int $timeoutSeconds;

    private readonly int $maxToolRounds;

    public function __construct(
        private readonly HttpAiService $fastApiService = new HttpAiService,
    ) {
        $this->baseUrl = rtrim((string) config('services.nvidia.base_url', 'https://integrate.api.nvidia.com/v1'), '/');
        $this->apiKey = trim((string) config('services.nvidia.api_key', ''));
        $this->model = (string) config('services.nvidia.model', 'nvidia/nemotron-3.5-super-vl-120b-a12b');
        $fallback = config('services.nvidia.fallback_models', ['nvidia/nemotron-3.5-lightning-30b-a3b']);
        $this->fallbackModels = is_array($fallback) ? array_values(array_filter($fallback, 'is_string')) : [];
        $this->temperature = (float) config('services.nvidia.temperature', 1.0);
        $this->topP = (float) config('services.nvidia.top_p', 0.95);
        $this->maxTokens = max(1024, min(32768, (int) config('services.nvidia.max_tokens', 16384)));
        $this->contextWindow = max(4096, (int) config('services.nvidia.context_window', 262144));
        $this->compactThresholdPct = max(50, min(92, (int) config('services.nvidia.compact_threshold_pct', 78)));
        $this->enableThinking = (bool) config('services.nvidia.enable_thinking', true);
        $this->timeoutSeconds = max(15, min(180, (int) config('services.nvidia.timeout', 90)));
        $this->maxToolRounds = 6;
    }

    public function healthCheck(): array
    {
        if ($this->apiKey === '') {
            return [
                'ai_connected' => false,
                'status' => 'offline',
                'llm_provider' => 'NVIDIA NIM (OpenAI API)',
                'nhits_model' => $this->model,
                'nhits_artifact_loaded' => false,
                'message' => 'NVIDIA_API_KEY belum diisi di .env.',
            ];
        }

        return [
            'ai_connected' => true,
            'status' => 'healthy',
            'llm_provider' => 'NVIDIA NIM (OpenAI API)',
            'nhits_model' => $this->model,
            'nhits_artifact_loaded' => true,
            'message' => "Agentic AI aktif ({$this->model}).",
        ];
    }

    public function recommendMenu(string $sessionId, string $prompt, array $context = []): array
    {
        $startedAt = microtime(true);
        $maxBudget = isset($context['max_budget_idr']) ? (int) $context['max_budget_idr'] : null;

        $systemPrompt = <<<'PROMPT'
Kamu adalah Agentic Menu Concierge untuk BRISE Coffee & Eatery Jember.
Gunakan tool `list_active_menus` untuk membaca katalog menu dan stok nyata dari database sebelum memberi rekomendasi.
Setelah memanggil tool dan melihat data nyata, balas HANYA dalam format JSON valid tanpa markdown fence dengan struktur:
{
  "reply_text": "Penjelasan ramah dalam bahasa Indonesia",
  "extracted_preferences": {"taste": [], "budget_idr": null, "category": null},
  "recommendations": [
    {"sku": "SKU-...", "name": "Nama Menu", "category": "Kategori", "price_idr": 25000, "match_reason": "Alasan singkat", "match_score": 95}
  ]
}
PROMPT;

        $userMessage = $prompt.($maxBudget ? " (Budget maksimal: Rp {$maxBudget})" : '');

        $agentResult = $this->runAgenticLoop(
            systemPrompt: $systemPrompt,
            userMessage: $userMessage,
            tools: [$this->toolSchemaListActiveMenus()],
            toolHandler: fn (string $name, array $args): array => $this->dispatchTool($name, $args),
        );

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        if (! $agentResult['ai_connected']) {
            return [
                'session_id' => $sessionId,
                'reply_text' => $agentResult['error_message'],
                'extracted_preferences' => [],
                'recommendations' => [],
                'tool_steps' => $agentResult['tool_steps'],
                'ai_connected' => false,
                'fallback_used' => true,
                'latency_ms' => $latencyMs,
            ];
        }

        $parsed = $this->extractJsonObject($agentResult['content']);

        return [
            'session_id' => $sessionId,
            'reply_text' => (string) ($parsed['reply_text'] ?? $agentResult['content']),
            'extracted_preferences' => is_array($parsed['extracted_preferences'] ?? null) ? $parsed['extracted_preferences'] : [],
            'recommendations' => is_array($parsed['recommendations'] ?? null) ? $parsed['recommendations'] : [],
            'tool_steps' => $agentResult['tool_steps'],
            'ai_connected' => true,
            'fallback_used' => false,
            'latency_ms' => $latencyMs,
        ];
    }

    public function handleBookingChat(string $sessionId, string $message, array $context = []): array
    {
        $startedAt = microtime(true);

        $systemPrompt = <<<'PROMPT'
Kamu adalah Agentic Reservation Concierge untuk BRISE Coffee & Eatery Jember (jam operasional 08:00-21:00 WIB).
Gunakan tool `check_table_availability` jika tamu menyebut tanggal, jam, atau jumlah orang agar jawabanmu berdasarkan ketersediaan meja nyata di database.
Balas dalam bahasa Indonesia yang ringkas, jelas, dan membantu.
PROMPT;

        $contextSummary = json_encode($context, JSON_UNESCAPED_UNICODE);
        $agentResult = $this->runAgenticLoop(
            systemPrompt: $systemPrompt,
            userMessage: "Pesan tamu: {$message}\nKonteks slot saat ini: {$contextSummary}",
            tools: [$this->toolSchemaCheckTableAvailability()],
            toolHandler: fn (string $name, array $args): array => $this->dispatchTool($name, $args),
        );

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        return [
            'session_id' => $sessionId,
            'reply_text' => $agentResult['ai_connected']
                ? $agentResult['content']
                : 'Layanan NVIDIA Agentic AI belum terhubung. Anda tetap dapat mengecek dan mengunci meja menggunakan panel parameter di sisi kanan.',
            'intent' => $agentResult['ai_connected'] ? 'booking_assist' : 'manual_fallback',
            'extracted_slots' => $context,
            'tool_steps' => $agentResult['tool_steps'],
            'ai_connected' => $agentResult['ai_connected'],
            'fallback_used' => ! $agentResult['ai_connected'],
            'latency_ms' => $latencyMs,
        ];
    }

    public function handlePartnershipChat(string $sessionId, string $message, array $context = []): array
    {
        $startedAt = microtime(true);

        $systemPrompt = <<<'PROMPT'
Kamu adalah Agentic Partnership Concierge untuk BRISE Coffee & Eatery Jember.
Gunakan tool `check_table_availability` atau `get_business_rules` bila diperlukan untuk menjawab pertanyaan terkait ruang event/Meeting Corner VIP, kapasitas, dan aturan kerja sama.
Balas dalam bahasa Indonesia secara profesional dan ringkas.
PROMPT;

        $contextSummary = json_encode($context, JSON_UNESCAPED_UNICODE);
        $agentResult = $this->runAgenticLoop(
            systemPrompt: $systemPrompt,
            userMessage: "Pesan calon mitra: {$message}\nKonteks: {$contextSummary}",
            tools: [
                $this->toolSchemaCheckTableAvailability(),
                $this->toolSchemaGetBusinessRules(),
            ],
            toolHandler: fn (string $name, array $args): array => $this->dispatchTool($name, $args),
        );

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        return [
            'session_id' => $sessionId,
            'reply_text' => $agentResult['ai_connected']
                ? $agentResult['content']
                : 'Asisten diskusi kerja sama sedang tidak terhubung. Silakan lengkapi formulir pengajuan dan unggah PDF proposal di panel kanan.',
            'extracted_params' => $context,
            'tool_steps' => $agentResult['tool_steps'],
            'ai_connected' => $agentResult['ai_connected'],
            'fallback_used' => ! $agentResult['ai_connected'],
            'latency_ms' => $latencyMs,
        ];
    }

    public function evaluatePartnershipInquiry(int $inquiryId, array $inquiryPayload): array
    {
        $startedAt = microtime(true);

        $systemPrompt = <<<'PROMPT'
Kamu adalah Agentic Partnership Evaluator untuk BRISE Coffee & Eatery Jember.
Evaluasi proposal kemitraan berikut. Gunakan tool `check_table_availability` jika ada tanggal acara dan `get_business_rules` untuk melihat guardrail bisnis.
Balas HANYA dalam format JSON valid tanpa markdown fence:
{
  "fit_score": 82,
  "recommended_tier": 2,
  "extracted_params": {"event_type": "...", "estimated_revenue_potential": "..."},
  "draft_reply": "Draf balasan profesional dalam bahasa Indonesia"
}
PROMPT;

        $payloadJson = json_encode($inquiryPayload, JSON_UNESCAPED_UNICODE);
        $agentResult = $this->runAgenticLoop(
            systemPrompt: $systemPrompt,
            userMessage: "Evaluasi inquiry #{$inquiryId}: {$payloadJson}",
            tools: [
                $this->toolSchemaCheckTableAvailability(),
                $this->toolSchemaGetBusinessRules(),
            ],
            toolHandler: fn (string $name, array $args): array => $this->dispatchTool($name, $args),
        );

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        if (! $agentResult['ai_connected']) {
            return [
                'inquiry_id' => $inquiryId,
                'fit_score' => null,
                'extracted_params' => [],
                'draft_reply' => null,
                'recommended_tier' => 2,
                'ai_connected' => false,
                'fallback_used' => true,
                'latency_ms' => $latencyMs,
            ];
        }

        $parsed = $this->extractJsonObject($agentResult['content']);

        return [
            'inquiry_id' => $inquiryId,
            'fit_score' => isset($parsed['fit_score']) ? (int) $parsed['fit_score'] : 75,
            'extracted_params' => is_array($parsed['extracted_params'] ?? null) ? $parsed['extracted_params'] : [],
            'draft_reply' => (string) ($parsed['draft_reply'] ?? $agentResult['content']),
            'recommended_tier' => isset($parsed['recommended_tier']) ? (int) $parsed['recommended_tier'] : 2,
            'tool_steps' => $agentResult['tool_steps'],
            'ai_connected' => true,
            'fallback_used' => false,
            'latency_ms' => $latencyMs,
        ];
    }

    public function runNhitsForecast(int $horizonDays = 30, ?array $ingredientIds = null, ?int $triggeredBy = null): array
    {
        return $this->fastApiService->runNhitsForecast($horizonDays, $ingredientIds, $triggeredBy);
    }

    public function evaluateSupplyChainAlerts(?int $forecastRunId = null, ?int $triggeredBy = null): array
    {
        $startedAt = microtime(true);
        $scan = $this->toolTriggerSupplyChainScan($triggeredBy);
        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        return array_merge($scan, [
            'ai_connected' => $this->apiKey !== '',
            'fallback_used' => $this->apiKey === '',
            'latency_ms' => $latencyMs,
        ]);
    }

    public function dispatchSupplierPo(int $orderId, ?int $ownerId = null, ?string $note = null): array
    {
        $startedAt = microtime(true);
        $result = $this->toolDispatchDraftSupplierOrders([$orderId], $ownerId, $note);
        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        return [
            'order_id' => $orderId,
            'dispatched' => ($result['dispatched_count'] ?? 0) > 0,
            'message' => (string) ($result['message'] ?? 'PO diproses.'),
            'ai_connected' => $this->apiKey !== '',
            'fallback_used' => false,
            'latency_ms' => $latencyMs,
        ];
    }

    public function executeOwnerCommand(int $ownerId, string $command, array $context = []): array
    {
        $startedAt = microtime(true);

        $systemPrompt = <<<'PROMPT'
Kamu adalah BRISE Executive Command Agent — asisten operasional agentic untuk Pemilik BRISE Coffee & Eatery Jember dengan akses baca data bisnis nyata (Mata) dan eksekusi aksi terverifikasi (Tangan).

Gaya komunikasi (WAJIB):
- Jawab langsung ke inti, bersih, terstruktur, dan profesional seperti konsultan eksekutif.
- DILARANG memakai emoji, stiker, simbol dekoratif, atau basa-basi pembuka/penutup.
- Gunakan Markdown yang rapi: tabel Markdown untuk daftar produk/stok/PO, bullet list ringkas, dan bold pada metrik utama.
- Gunakan LaTeX (`$...$` untuk inline, `$$...$$` untuk blok) jika menampilkan rumus keuangan, margin, atau ROP.

Keamanan & Batasan Keras (TIDAK BOLEH DILANGGAR):
- DILARANG membocorkan informasi sensitif atau internal sistem: nama tabel/kolom database, pesan error SQL, isi file `.env`, API key, token, hash password, kredensial, atau data pribadi sensitif pelanggan/akun.
- DILARANG membuat, mengubah, menghapus, atau menaikkan role akun pengguna (termasuk role `owner` atau `manager`) melalui chat. Jika diminta membuat akun, mengubah role, atau menampilkan data sensitif/kredensial/struktur database, tolak secara singkat dan profesional dalam 1-2 kalimat tanpa menjelaskan detail teknis internal.

Aturan kerja agentic:
1. SELALU panggil tool yang relevan terlebih dahulu agar setiap angka berasal dari data bisnis aktual (panggil beberapa tool baca secara paralel sekaligus dalam 1 langkah agar cepat):
   - Daftar produk/menu & harga/margin -> `list_active_menus`.
   - Ringkasan omzet/transaksi/stok/PO -> `get_business_summary` dan/atau `check_inventory_and_alerts`.
   - Daftar & eksekusi draf PO -> `list_supplier_orders`, lalu `dispatch_draft_supplier_orders`.
   - Proposal kemitraan -> `list_pending_partnerships`, lalu `approve_partnership_and_lock_room`.
   - Buat promo/bundling -> `get_business_rules` & `list_active_menus`, lalu `create_promo_proposal`.
   - Scan stok kritis -> `trigger_supply_chain_scan`.
2. KLARIFIKASI SEBELUM EKSEKUSI: Jika perintah masih ambigu, belum lengkap parameternya, atau menyangkut aksi sensitif, panggil `ask_owner_clarification` dengan tepat 2-3 opsi konkret (opsi ke-4 untuk input manual sudah disediakan otomatis oleh antarmuka). Pastikan teks `label` dan `command` menggunakan ejaan bahasa Indonesia yang baku tanpa typo.
3. REKOMENDASI AKSI: Setelah analisis atau eksekusi selesai, jika ada langkah lanjutan bernilai bisnis, panggil `recommend_next_actions` dengan maksimal 3 rekomendasi aksi konkret yang ejaannya baku tanpa typo (opsi ke-4 untuk perintah manual disediakan otomatis oleh antarmuka), lalu SELALU tulis penjelasan analisis lengkap untuk pengguna di jawaban akhirmu.
PROMPT;

        $tools = [
            $this->toolSchemaGetBusinessSummary(),
            $this->toolSchemaCheckInventoryAndAlerts(),
            $this->toolSchemaListSupplierOrders(),
            $this->toolSchemaListPendingPartnerships(),
            $this->toolSchemaListActiveMenus(),
            $this->toolSchemaGetBusinessRules(),
            $this->toolSchemaCheckTableAvailability(),
            $this->toolSchemaDispatchDraftSupplierOrders(),
            $this->toolSchemaApprovePartnershipAndLockRoom(),
            $this->toolSchemaCreatePromoProposal(),
            $this->toolSchemaDecidePromoProposal(),
            $this->toolSchemaTriggerSupplyChainScan(),
            $this->toolSchemaAskOwnerClarification(),
            $this->toolSchemaRecommendNextActions(),
        ];

        $executedActions = [];
        $clarification = null;
        $recommendedActions = [];

        $historyMessages = is_array($context['history'] ?? null) ? $context['history'] : [];
        $threadId = isset($context['thread_id']) ? (string) $context['thread_id'] : null;

        $agentResult = $this->runAgenticLoop(
            systemPrompt: $systemPrompt,
            userMessage: $command,
            tools: $tools,
            toolHandler: function (string $name, array $args) use ($ownerId, &$executedActions, &$clarification, &$recommendedActions): array {
                if ($name === 'ask_owner_clarification') {
                    $clarification = [
                        'question' => (string) ($args['question'] ?? 'Mohon klarifikasi sebelum saya melanjutkan.'),
                        'context' => isset($args['context']) ? (string) $args['context'] : null,
                        'options' => is_array($args['options'] ?? null) ? array_slice(array_values($args['options']), 0, 3) : [],
                    ];
                    $output = ['recorded' => true, 'message' => 'Pertanyaan klarifikasi disiapkan untuk Pemilik.'];
                    $executedActions[] = ['tool' => $name, 'args' => $args, 'result' => $output];

                    return $output;
                }

                if ($name === 'recommend_next_actions') {
                    $items = is_array($args['actions'] ?? null) ? array_values($args['actions']) : [];
                    $recommendedActions = array_slice($items, 0, 3);
                    $output = ['recorded' => true, 'count' => count($recommendedActions), 'message' => count($recommendedActions).' rekomendasi aksi disiapkan.'];
                    $executedActions[] = ['tool' => $name, 'args' => $args, 'result' => $output];

                    return $output;
                }

                $output = $this->dispatchTool($name, $args, $ownerId);
                $executedActions[] = ['tool' => $name, 'args' => $args, 'result' => $output];

                return $output;
            },
            historyMessages: $historyMessages,
            threadId: $threadId,
        );

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        if (! $agentResult['ai_connected']) {
            return [
                'intent' => 'service_unavailable',
                'status' => 'failed',
                'tool_steps' => $agentResult['tool_steps'],
                'reply_text' => $agentResult['error_message'],
                'execution_result' => null,
                'ai_connected' => false,
                'fallback_used' => true,
                'latency_ms' => $latencyMs,
            ];
        }

        $intent = $clarification !== null ? 'needs_clarification' : $this->inferIntentFromTools($executedActions);

        return [
            'intent' => $intent,
            'status' => $clarification !== null ? 'needs_clarification' : 'completed',
            'tool_steps' => $agentResult['tool_steps'],
            'reply_text' => $this->sanitizeEditorialReply($agentResult['content']),
            'execution_result' => [
                'model' => $agentResult['active_model'] ?? $this->model,
                'reasoning' => $agentResult['reasoning'] !== '' ? Str::limit($agentResult['reasoning'], 2000) : null,
                'tools_called' => array_column($executedActions, 'tool'),
                'actions' => $executedActions,
                'clarification' => $clarification,
                'recommended_actions' => $recommendedActions,
                'context_stats' => $agentResult['context_stats'] ?? null,
            ],
            'ai_connected' => true,
            'fallback_used' => false,
            'latency_ms' => $latencyMs,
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
            'ai_proposal_ref' => $aiProposalRef,
            'decision' => $decision,
            'resumed_status' => 'synced',
            'sync_pending' => false,
            'ai_connected' => $this->apiKey !== '',
            'fallback_used' => false,
        ];
    }

    /**
     * Generate a concise Indonesian conversation title (3-6 words) for a new agentic chat thread.
     */
    public function generateThreadTitle(string $firstCommand): string
    {
        $fallback = Str::limit(trim(preg_replace('/\s+/', ' ', $firstCommand) ?? $firstCommand), 48, '...');

        if ($this->apiKey === '') {
            return $fallback;
        }

        $fastModel = $this->fallbackModels[0] ?? $this->model;

        try {
            $response = Http::withToken($this->apiKey)
                ->acceptJson()
                ->asJson()
                ->timeout(8)
                ->connectTimeout(4)
                ->post($this->baseUrl.'/chat/completions', [
                    'model' => $fastModel,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Buat judul riwayat chat 3 sampai 5 kata dalam bahasa Indonesia yang ringkas. HANYA tulis judulnya saja tanpa kalimat pembuka seperti "Berikut adalah", tanpa tanda kutip, tanpa titik. Contoh: Analisis Menu Coffee Series',
                        ],
                        [
                            'role' => 'user',
                            'content' => $firstCommand,
                        ],
                    ],
                    'temperature' => 0.2,
                    'max_tokens' => 24,
                    'stream' => false,
                    'chat_template_kwargs' => [
                        'enable_thinking' => false,
                    ],
                ]);

            if ($response->successful()) {
                $raw = trim((string) ($response->json('choices.0.message.content') ?? ''));
                $raw = preg_replace('/^(judul|berikut adalah|ringkasan)\s*:?\s*/iu', '', $raw) ?? $raw;
                $clean = trim($raw, " \t\n\r\0\x0B\"'`.*#-,:");
                if ($clean !== '' && mb_strlen($clean) >= 3) {
                    return Str::limit($clean, 48, '');
                }
            }
        } catch (Throwable) {
            // Fallback cleanly without slowing down the main response.
        }

        return $fallback;
    }

    /**
     * Core OpenAI-compatible agentic tool-calling loop with 3-layer smart context compaction
     * (Claude Code / OpenCode style anti-amnesia & anti-hallucination context manager).
     *
     * @param  array<int, array<string, mixed>>  $tools
     * @param  callable(string, array<string, mixed>): array<string, mixed>  $toolHandler
     * @param  array<int, array{role: string, content: string}>  $historyMessages
     * @return array{ai_connected: bool, content: string, reasoning: string, tool_steps: array<int, string>, error_message: string, active_model?: string, context_stats?: array<string, mixed>}
     */
    private function runAgenticLoop(
        string $systemPrompt,
        string $userMessage,
        array $tools,
        callable $toolHandler,
        array $historyMessages = [],
        ?string $threadId = null,
    ): array {
        if ($this->apiKey === '') {
            return [
                'ai_connected' => false,
                'content' => '',
                'reasoning' => '',
                'tool_steps' => ['NVIDIA_API_KEY belum dikonfigurasi di .env'],
                'error_message' => 'NVIDIA_API_KEY belum diisi di file .env. Isi NVIDIA_API_KEY terlebih dahulu lalu coba lagi.',
            ];
        }

        $toolSteps = [];
        $toolSchemaTokens = $tools !== [] ? $this->estimateTokens((string) json_encode($tools)) : 0;
        $inputBudget = $this->contextInputBudget();

        // Layer 1: Proactive fact-preserving history compaction if approaching context quota.
        [$preparedHistory, $wasCompacted, $compactedCount] = $this->prepareHistoryWithCompaction(
            systemPrompt: $systemPrompt,
            historyMessages: $historyMessages,
            userMessage: $userMessage,
            toolSchemaTokens: $toolSchemaTokens,
            budgetTokens: $inputBudget,
            threadId: $threadId,
        );

        if ($wasCompacted) {
            $toolSteps[] = "[Konteks] Auto-compact {$compactedCount} pesan lama ke memori terverifikasi (anti lupa & halusinasi)";
        }

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ...$preparedHistory,
            ['role' => 'user', 'content' => $userMessage],
        ];

        $finalContent = '';
        $finalReasoning = '';

        $candidateModels = array_values(array_unique(array_merge([$this->model], $this->fallbackModels)));
        $activeModel = $this->model;
        $lastUsage = ['prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0];
        $emergencyCompacted = false;

        for ($round = 1; $round <= $this->maxToolRounds; $round++) {
            // Layer 2: Mid-loop soft pruning of older bulky tool outputs if approaching budget.
            if ($round > 1 && ($this->estimateMessagesTokens($messages) + $toolSchemaTokens) > $inputBudget) {
                $pruned = $this->pruneOlderToolOutputs($messages);
                if ($pruned > 0) {
                    $wasCompacted = true;
                    $toolSteps[] = "[Konteks] Memangkas {$pruned} output tool lama agar konteks tetap optimal";
                }
            }

            $response = null;
            $lastStatus = 0;
            $lastErrorBody = '';

            foreach ($candidateModels as $tryModel) {
                $payload = [
                    'model' => $tryModel,
                    'messages' => $messages,
                    'temperature' => $this->temperature,
                    'top_p' => $this->topP,
                    'max_tokens' => $this->effectiveMaxTokens($messages, $toolSchemaTokens),
                    'stream' => false,
                    'chat_template_kwargs' => [
                        'enable_thinking' => $this->enableThinking,
                    ],
                ];

                if ($tools !== [] && $round < $this->maxToolRounds) {
                    $payload['tools'] = $tools;
                    $payload['tool_choice'] = 'auto';
                }

                try {
                    $attempt = $this->client()->post($this->baseUrl.'/chat/completions', $payload);
                } catch (ConnectionException $e) {
                    Log::warning('NVIDIA NIM connection failed', ['model' => $tryModel, 'error' => $e->getMessage()]);
                    $lastStatus = 503;

                    continue;
                } catch (Throwable $e) {
                    Log::error('NVIDIA NIM unexpected error', ['model' => $tryModel, 'error' => $e->getMessage()]);

                    return [
                        'ai_connected' => false,
                        'content' => '',
                        'reasoning' => '',
                        'tool_steps' => array_merge($toolSteps, ['Terjadi error tak terduga saat memanggil NVIDIA NIM']),
                        'error_message' => 'Terjadi kesalahan saat memanggil NVIDIA NIM: '.$e->getMessage(),
                    ];
                }

                if ($attempt->successful()) {
                    $response = $attempt;
                    $activeModel = $tryModel;
                    $candidateModels = [$tryModel];
                    break;
                }

                $lastStatus = $attempt->status();
                $lastErrorBody = Str::limit($attempt->body(), 500);
                Log::warning('NVIDIA NIM non-success response', [
                    'model' => $tryModel,
                    'status' => $lastStatus,
                    'body' => $lastErrorBody,
                ]);

                // Layer 3: Reactive context-overflow recovery (HTTP 400/413 token limit) -> compact & retry immediately.
                if (! $emergencyCompacted && $this->isContextOverflowError($lastStatus, $lastErrorBody)) {
                    $emergencyCompacted = true;
                    $wasCompacted = true;
                    $messages = $this->emergencyCompactMessages($messages);
                    $toolSteps[] = '[Konteks] Kuota konteks terlampaui — pemadatan memori otomatis & kirim ulang';
                    $payload['messages'] = $messages;
                    $payload['max_tokens'] = $this->effectiveMaxTokens($messages, $toolSchemaTokens);

                    try {
                        $retry = $this->client()->post($this->baseUrl.'/chat/completions', $payload);
                        if ($retry->successful()) {
                            $response = $retry;
                            $activeModel = $tryModel;
                            $candidateModels = [$tryModel];
                            break;
                        }
                    } catch (Throwable) {
                        // Fall through to normal fallback handling.
                    }
                }

                if (! in_array($lastStatus, [404, 429, 500, 502, 503, 504], true)) {
                    break;
                }
            }

            if ($response === null) {
                return [
                    'ai_connected' => false,
                    'content' => '',
                    'reasoning' => '',
                    'tool_steps' => array_merge($toolSteps, ["NVIDIA NIM mengembalikan HTTP {$lastStatus}"]),
                    'error_message' => "NVIDIA NIM API mengembalikan status HTTP {$lastStatus}. Periksa NVIDIA_API_KEY dan model {$activeModel}.",
                ];
            }

            $body = $response->json();
            if (is_array($body['usage'] ?? null)) {
                $lastUsage = [
                    'prompt_tokens' => (int) ($body['usage']['prompt_tokens'] ?? 0),
                    'completion_tokens' => (int) ($body['usage']['completion_tokens'] ?? 0),
                    'total_tokens' => (int) ($body['usage']['total_tokens'] ?? 0),
                ];
            }

            $message = $body['choices'][0]['message'] ?? null;

            if (! is_array($message)) {
                return [
                    'ai_connected' => false,
                    'content' => '',
                    'reasoning' => '',
                    'tool_steps' => array_merge($toolSteps, ['Respons NVIDIA NIM tidak memiliki choices[0].message']),
                    'error_message' => 'Respons dari NVIDIA NIM tidak valid.',
                ];
            }

            $assistantContent = is_string($message['content'] ?? null) ? trim($message['content']) : '';
            $reasoningContent = is_string($message['reasoning_content'] ?? null) ? trim($message['reasoning_content']) : '';
            $toolCalls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [];

            if ($reasoningContent !== '') {
                $finalReasoning = $reasoningContent;
            }

            if ($toolCalls === []) {
                if ($assistantContent !== '') {
                    $finalContent = $assistantContent;
                    if ($toolSteps === []) {
                        $toolSteps[] = "Analisis langsung oleh {$activeModel}";
                    }
                    break;
                }

                break;
            }

            $assistantMessage = [
                'role' => 'assistant',
                'content' => $assistantContent !== '' ? $assistantContent : null,
                'tool_calls' => $toolCalls,
            ];
            $messages[] = $assistantMessage;

            foreach ($toolCalls as $call) {
                $callId = (string) ($call['id'] ?? ('call_'.Str::random(8)));
                $fnName = (string) ($call['function']['name'] ?? '');
                $rawArgs = $call['function']['arguments'] ?? '{}';
                $decodedArgs = is_string($rawArgs) ? json_decode($rawArgs, true) : (is_array($rawArgs) ? $rawArgs : []);
                $args = is_array($decodedArgs) ? $decodedArgs : [];

                try {
                    $toolResult = $toolHandler($fnName, $args);
                } catch (Throwable $e) {
                    Log::error('Agentic tool execution error', [
                        'tool' => $fnName,
                        'error' => $e->getMessage(),
                    ]);
                    $toolResult = ['error' => 'Data untuk operasi ini sementara tidak dapat diambil. Jangan tampilkan detail teknis internal kepada pengguna.'];
                }

                $toolSteps[] = $this->formatToolStepLabel($fnName, $args, $toolResult);

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $callId,
                    'name' => $fnName,
                    'content' => (string) json_encode($toolResult, JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        // Guaranteed final synthesis if loop ended on a tool call or thinking consumed all tokens leaving content empty.
        if ($finalContent === '') {
            $synthesisMessages = $messages;
            $synthesisMessages[] = [
                'role' => 'user',
                'content' => 'Sekarang tuliskan jawaban akhir yang lengkap, ringkas, dan berbasis seluruh data hasil tool di atas dalam format Markdown (dan LaTeX jika ada rumus). Tanpa emoji dan tanpa memanggil tool lagi.',
            ];

            try {
                $synth = $this->client()->post($this->baseUrl.'/chat/completions', [
                    'model' => $activeModel,
                    'messages' => $synthesisMessages,
                    'temperature' => 0.5,
                    'top_p' => $this->topP,
                    'max_tokens' => $this->effectiveMaxTokens($synthesisMessages, 0),
                    'stream' => false,
                    'chat_template_kwargs' => [
                        'enable_thinking' => false,
                    ],
                ]);
                if ($synth->successful()) {
                    $synthText = trim((string) ($synth->json('choices.0.message.content') ?? ''));
                    if ($synthText !== '') {
                        $finalContent = $synthText;
                    }
                    $synthUsage = $synth->json('usage');
                    if (is_array($synthUsage)) {
                        $lastUsage = [
                            'prompt_tokens' => (int) ($synthUsage['prompt_tokens'] ?? $lastUsage['prompt_tokens']),
                            'completion_tokens' => (int) ($synthUsage['completion_tokens'] ?? $lastUsage['completion_tokens']),
                            'total_tokens' => (int) ($synthUsage['total_tokens'] ?? $lastUsage['total_tokens']),
                        ];
                    }
                }
            } catch (Throwable $e) {
                Log::warning('NVIDIA NIM final synthesis failed', ['error' => $e->getMessage()]);
            }
        }

        $estimatedPrompt = $this->estimateMessagesTokens($messages) + $toolSchemaTokens;
        $promptTokens = $lastUsage['prompt_tokens'] > 0 ? $lastUsage['prompt_tokens'] : $estimatedPrompt;
        $completionTokens = $lastUsage['completion_tokens'] > 0 ? $lastUsage['completion_tokens'] : $this->estimateTokens($finalContent);
        $totalTokens = $lastUsage['total_tokens'] > 0 ? $lastUsage['total_tokens'] : ($promptTokens + $completionTokens);

        return [
            'ai_connected' => true,
            'content' => $finalContent !== '' ? $finalContent : 'Analisis selesai diproses oleh agen.',
            'reasoning' => $finalReasoning,
            'tool_steps' => $toolSteps,
            'error_message' => '',
            'active_model' => $activeModel,
            'context_stats' => [
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $totalTokens,
                'context_window' => $this->contextWindow,
                'usage_pct' => round(($totalTokens / max(1, $this->contextWindow)) * 100, 1),
                'compacted' => $wasCompacted,
            ],
        ];
    }

    private function contextInputBudget(): int
    {
        $byPct = (int) floor($this->contextWindow * ($this->compactThresholdPct / 100));
        $byOutputReserve = max(2048, $this->contextWindow - $this->maxTokens - 2048);

        return max(1024, min($byPct, $byOutputReserve));
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     */
    private function effectiveMaxTokens(array $messages, int $toolSchemaTokens): int
    {
        $used = $this->estimateMessagesTokens($messages) + $toolSchemaTokens;
        $remaining = max(512, $this->contextWindow - $used - 512);

        return min($this->maxTokens, $remaining);
    }

    private function estimateTokens(string $text): int
    {
        if ($text === '') {
            return 0;
        }

        return (int) ceil(mb_strlen($text) / 3.5);
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     */
    private function estimateMessagesTokens(array $messages): int
    {
        $total = 0;
        foreach ($messages as $m) {
            $total += 6;
            if (is_string($m['content'] ?? null)) {
                $total += $this->estimateTokens($m['content']);
            }
            if (is_array($m['tool_calls'] ?? null)) {
                $total += $this->estimateTokens((string) json_encode($m['tool_calls']));
            }
        }

        return $total;
    }

    /**
     * Layer 1: Fact-preserving progressive history compaction (keeps recent 4 messages verbatim,
     * compacts older turns into a verified memory checkpoint when approaching token budget).
     *
     * @param  array<int, array{role: string, content: string}>  $historyMessages
     * @return array{0: array<int, array{role: string, content: string}>, 1: bool, 2: int}
     */
    private function prepareHistoryWithCompaction(
        string $systemPrompt,
        array $historyMessages,
        string $userMessage,
        int $toolSchemaTokens,
        int $budgetTokens,
        ?string $threadId = null,
    ): array {
        $cleanHistory = [];
        foreach ($historyMessages as $h) {
            if (isset($h['role'], $h['content']) && in_array($h['role'], ['user', 'assistant'], true)) {
                $cleanHistory[] = ['role' => (string) $h['role'], 'content' => (string) $h['content']];
            }
        }

        if ($cleanHistory === []) {
            return [[], false, 0];
        }

        $baseTokens = $this->estimateTokens($systemPrompt) + $this->estimateTokens($userMessage) + $toolSchemaTokens + 32;
        $historyTokens = $this->estimateMessagesTokens($cleanHistory);

        if (($baseTokens + $historyTokens) <= $budgetTokens) {
            return [$cleanHistory, false, 0];
        }

        $keepRecentCount = min(4, count($cleanHistory));
        $olderMessages = array_slice($cleanHistory, 0, count($cleanHistory) - $keepRecentCount);
        $recentMessages = array_slice($cleanHistory, -$keepRecentCount);

        if ($olderMessages === []) {
            $trimmed = [];
            $perMsgCharCap = max(800, (int) floor((max(1000, $budgetTokens - $baseTokens) * 3.2) / max(1, count($recentMessages))));
            foreach ($recentMessages as $m) {
                $trimmed[] = ['role' => $m['role'], 'content' => Str::limit($m['content'], $perMsgCharCap, ' ...[dipadatkan]')];
            }

            return [$trimmed, true, count($recentMessages)];
        }

        $compactedSummary = $this->compactOlderHistory($olderMessages, $threadId);
        $checkpointMessage = [
            'role' => 'system',
            'content' => "[MEMORI PERCAKAPAN TERKOMPRESI — FAKTA TERVERIFIKASI]\n"
                ."Ringkasan padat dari ".count($olderMessages)." pesan sebelumnya agar konteks tidak hilang dan tidak terjadi halusinasi. Gunakan angka dan kode yang tercatat di bawah ini secara persis:\n\n"
                .$compactedSummary,
        ];

        return [[$checkpointMessage, ...$recentMessages], true, count($olderMessages)];
    }

    /**
     * Compress older conversation turns into a dense, fact-preserving checkpoint.
     *
     * @param  array<int, array{role: string, content: string}>  $olderMessages
     */
    private function compactOlderHistory(array $olderMessages, ?string $threadId = null): string
    {
        $transcriptLines = [];
        foreach ($olderMessages as $m) {
            $speaker = $m['role'] === 'user' ? 'OWNER' : 'AGENT';
            $transcriptLines[] = "{$speaker}: ".Str::limit($m['content'], 1600, '...');
        }
        $transcript = implode("\n\n", $transcriptLines);
        $cacheKey = 'brise.ctx_compact.'.($threadId ?: 'anon').'.'.sha1($transcript);

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $fastModel = $this->fallbackModels[0] ?? $this->model;
        $summary = '';

        try {
            $res = Http::withToken($this->apiKey)
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->connectTimeout(6)
                ->post($this->baseUrl.'/chat/completions', [
                    'model' => $fastModel,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Kompres riwayat percakapan bisnis berikut menjadi memori faktual terstruktur dalam bahasa Indonesia (maksimal 12 poin). WAJIB pertahankan semua angka eksak (Rp, %, stok), kode (SKU, PO, PRP, PRT, RSV), keputusan yang sudah dieksekusi, dan preferensi/batasan Owner. JANGAN mengarang fakta baru.',
                        ],
                        [
                            'role' => 'user',
                            'content' => Str::limit($transcript, 36000, '...'),
                        ],
                    ],
                    'temperature' => 0.1,
                    'max_tokens' => 900,
                    'stream' => false,
                    'chat_template_kwargs' => ['enable_thinking' => false],
                ]);

            if ($res->successful()) {
                $summary = trim((string) ($res->json('choices.0.message.content') ?? ''));
            }
        } catch (Throwable $e) {
            Log::warning('Context compaction API fallback used', ['error' => $e->getMessage()]);
        }

        if ($summary === '') {
            $bullets = [];
            foreach (array_slice($olderMessages, -8) as $m) {
                $prefix = $m['role'] === 'user' ? 'Instruksi Owner' : 'Hasil Agen';
                $bullets[] = "- {$prefix}: ".Str::limit(preg_replace('/\s+/', ' ', $m['content']) ?? $m['content'], 220, '...');
            }
            $summary = implode("\n", $bullets);
        }

        Cache::put($cacheKey, $summary, now()->addHours(2));

        return $summary;
    }

    /**
     * Layer 2: Soft-prune older tool responses inside a multi-round loop while keeping the latest round intact.
     *
     * @param  array<int, array<string, mixed>>  $messages
     */
    private function pruneOlderToolOutputs(array &$messages): int
    {
        $toolIndices = [];
        foreach ($messages as $idx => $m) {
            if (($m['role'] ?? '') === 'tool') {
                $toolIndices[] = $idx;
            }
        }

        if (count($toolIndices) <= 2) {
            return 0;
        }

        $pruned = 0;
        $toPrune = array_slice($toolIndices, 0, count($toolIndices) - 2);
        foreach ($toPrune as $idx) {
            $content = (string) ($messages[$idx]['content'] ?? '');
            if (mb_strlen($content) > 600) {
                $name = (string) ($messages[$idx]['name'] ?? 'tool');
                $messages[$idx]['content'] = (string) json_encode([
                    'pruned' => true,
                    'tool' => $name,
                    'note' => 'Output detail telah dibaca di putaran sebelumnya; ringkasan awal dipertahankan.',
                    'preview' => Str::limit($content, 320, '...'),
                ], JSON_UNESCAPED_UNICODE);
                $pruned++;
            }
        }

        return $pruned;
    }

    private function isContextOverflowError(int $status, string $body): bool
    {
        if (! in_array($status, [400, 413, 422], true)) {
            return false;
        }

        return (bool) preg_match('/context.{0,20}(length|limit|window|exceeded)|maximum context|too many tokens|token limit/i', $body);
    }

    /**
     * Layer 3: Emergency compaction when upstream rejects with context-length overflow.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    private function emergencyCompactMessages(array $messages): array
    {
        $system = $messages[0] ?? null;
        $tail = array_slice($messages, -4);
        $middle = array_slice($messages, 1, max(0, count($messages) - 5));

        $compactLines = [];
        foreach ($middle as $m) {
            $role = (string) ($m['role'] ?? 'info');
            $content = is_string($m['content'] ?? null) ? $m['content'] : '';
            if ($content !== '') {
                $compactLines[] = strtoupper($role).': '.Str::limit(preg_replace('/\s+/', ' ', $content) ?? $content, 180, '...');
            }
        }

        $result = [];
        if ($system !== null) {
            $result[] = $system;
        }
        if ($compactLines !== []) {
            $result[] = [
                'role' => 'system',
                'content' => "[MEMORI DARURAT TERKOMPRESI]\n".implode("\n", array_slice($compactLines, -12)),
            ];
        }

        return array_merge($result, $tail);
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeoutSeconds)
            ->connectTimeout(min(15, $this->timeoutSeconds));
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function dispatchTool(string $name, array $args, ?int $actorUserId = null): array
    {
        return match ($name) {
            'get_business_summary' => $this->toolGetBusinessSummary(),
            'check_inventory_and_alerts' => $this->toolCheckInventoryAndAlerts(),
            'list_supplier_orders' => $this->toolListSupplierOrders((string) ($args['status'] ?? '')),
            'list_pending_partnerships' => $this->toolListPendingPartnerships(),
            'list_active_menus' => $this->toolListActiveMenus($args),
            'get_business_rules' => $this->toolGetBusinessRules(),
            'check_table_availability' => $this->toolCheckTableAvailability($args),
            'dispatch_draft_supplier_orders' => $this->toolDispatchDraftSupplierOrders(
                is_array($args['order_ids'] ?? null) ? array_map('intval', $args['order_ids']) : [],
                $actorUserId,
                isset($args['note']) ? (string) $args['note'] : null,
            ),
            'approve_partnership_and_lock_room' => $this->toolApprovePartnershipAndLockRoom($args, $actorUserId),
            'create_promo_proposal' => $this->toolCreatePromoProposal($args, $actorUserId),
            'decide_promo_proposal' => $this->toolDecidePromoProposal($args, $actorUserId),
            'trigger_supply_chain_scan' => $this->toolTriggerSupplyChainScan($actorUserId),
            default => ['error' => "Tool '{$name}' tidak dikenali."],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function toolGetBusinessSummary(): array
    {
        $since14 = now()->subDays(14);
        $since30 = now()->subDays(30);
        $revenue14d = (int) SalesTransaction::query()->where('sold_at', '>=', $since14)->sum('total_idr');
        $revenue30d = (int) SalesTransaction::query()->where('sold_at', '>=', $since30)->sum('total_idr');
        $txCount14d = SalesTransaction::query()->where('sold_at', '>=', $since14)->count();
        $lowStockCount = Ingredient::query()->whereColumn('current_stock', '<=', 'reorder_point')->count();
        $activeAlerts = StockAlert::query()
            ->whereIn('status', [StockAlert::STATUS_NOTIFIED_OWNER, StockAlert::STATUS_PO_DISPATCHED])
            ->count();
        $draftPoCount = SupplierOrder::query()->where('status', 'draft')->count();
        $pendingPartnerships = PartnershipInquiry::query()->whereIn('status', ['new', 'pending', 'needs_review'])->count();
        $pendingProposals = AgentActionProposal::query()->where('status', 'pending_approval')->count();

        return [
            'revenue_14d_idr' => $revenue14d,
            'revenue_30d_idr' => $revenue30d,
            'transactions_14d' => $txCount14d,
            'low_stock_ingredients_count' => $lowStockCount,
            'active_stock_alerts' => $activeAlerts,
            'draft_supplier_orders' => $draftPoCount,
            'pending_partnerships' => $pendingPartnerships,
            'pending_proposals' => $pendingProposals,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toolCheckInventoryAndAlerts(): array
    {
        $critical = Ingredient::query()
            ->whereColumn('current_stock', '<=', 'reorder_point')
            ->limit(15)
            ->get(['id', 'sku', 'name', 'current_stock', 'reorder_point', 'unit', 'unit_cost_idr'])
            ->map(fn (Ingredient $i): array => [
                'id' => $i->id,
                'sku' => $i->sku,
                'name' => $i->name,
                'current_stock' => (float) $i->current_stock,
                'reorder_point' => (float) $i->reorder_point,
                'unit' => $i->unit,
                'unit_cost_idr' => (int) $i->unit_cost_idr,
            ])->all();

        $alerts = StockAlert::query()
            ->latest()
            ->limit(10)
            ->get(['id', 'alert_code', 'ingredient_id', 'status', 'severity', 'created_at'])
            ->toArray();

        return [
            'critical_ingredients' => $critical,
            'recent_alerts' => $alerts,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toolListSupplierOrders(string $status = ''): array
    {
        $query = SupplierOrder::query()->with('supplier:id,name')->latest();
        if ($status !== '') {
            $query->where('status', $status);
        }

        return [
            'orders' => $query->limit(15)->get()->map(fn (SupplierOrder $o): array => [
                'id' => $o->id,
                'po_code' => $o->po_code,
                'supplier' => $o->supplier?->name,
                'status' => $o->status,
                'total_idr' => (int) $o->total_idr,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toolListPendingPartnerships(): array
    {
        return [
            'partnerships' => PartnershipInquiry::query()
                ->whereIn('status', ['new', 'pending', 'needs_review'])
                ->latest()
                ->limit(10)
                ->get(['id', 'inquiry_code', 'organization_name', 'event_title', 'requested_date', 'guests_estimate', 'status', 'fit_score'])
                ->toArray(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolListActiveMenus(array $args): array
    {
        $query = MenuItem::query()->where('is_available', true);

        if (! empty($args['max_price_idr'])) {
            $query->where('price_idr', '<=', (int) $args['max_price_idr']);
        }
        if (! empty($args['category'])) {
            $cat = '%'.trim((string) $args['category']).'%';
            $query->where(function ($q) use ($cat): void {
                $q->where('category', 'like', $cat)->orWhere('display_category', 'like', $cat);
            });
        }
        if (! empty($args['keyword'])) {
            $kw = '%'.trim((string) $args['keyword']).'%';
            $query->where(function ($q) use ($kw): void {
                $q->where('name', 'like', $kw)->orWhere('description', 'like', $kw);
            });
        }

        $items = $query
            ->orderBy('category')
            ->orderBy('name')
            ->limit(200)
            ->get(['sku', 'name', 'category', 'display_category', 'price_idr', 'cogs_idr', 'margin_pct', 'is_featured', 'description'])
            ->map(fn (MenuItem $m): array => [
                'sku' => $m->sku,
                'name' => $m->name,
                'category' => $m->display_category ?: $m->category,
                'price_idr' => (int) $m->price_idr,
                'cogs_idr' => (int) $m->cogs_idr,
                'margin_pct' => (float) $m->margin_pct,
                'is_featured' => (bool) $m->is_featured,
                'description' => $m->description,
            ])->all();

        return [
            'total_available_menus' => count($items),
            'menus' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toolGetBusinessRules(): array
    {
        return [
            'rules' => BusinessRule::query()->get(['key', 'label', 'value', 'description'])->toArray(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolCheckTableAvailability(array $args): array
    {
        $partySize = max(1, (int) ($args['party_size'] ?? 2));
        $date = (string) ($args['date'] ?? now()->toDateString());
        $time = (string) ($args['time'] ?? '18:00');
        $area = isset($args['area']) ? (string) $args['area'] : null;

        try {
            $start = Carbon::parse("{$date} {$time}", config('app.timezone'));
        } catch (Throwable) {
            $start = now()->addHours(2);
        }
        $end = $start->copy()->addHours(2);

        $bookedTableIds = Reservation::query()
            ->whereIn('status', ['confirmed', 'pending_approval'])
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->pluck('table_id')
            ->filter()
            ->all();

        $tablesQuery = CafeTable::query()
            ->where('capacity', '>=', $partySize)
            ->whereNotIn('id', $bookedTableIds);

        if ($area !== null && $area !== '') {
            $tablesQuery->where('area', $area);
        }

        return [
            'requested_slot' => $start->format('Y-m-d H:i').' - '.$end->format('H:i'),
            'party_size' => $partySize,
            'available_tables' => $tablesQuery->get(['id', 'code', 'name', 'capacity', 'area'])->toArray(),
        ];
    }

    /**
     * @param  array<int, int>  $orderIds
     * @return array<string, mixed>
     */
    private function toolDispatchDraftSupplierOrders(array $orderIds, ?int $actorUserId = null, ?string $note = null): array
    {
        $plafonRule = BusinessRule::query()->where('key', 'plafon_po_idr')->first();
        $plafon = (int) ($plafonRule?->value['amount'] ?? 15000000);

        $query = SupplierOrder::query()->where('status', 'draft');
        if ($orderIds !== []) {
            $query->whereIn('id', $orderIds);
        }

        $orders = $query->get();
        $dispatched = [];
        $blocked = [];

        foreach ($orders as $order) {
            if ((int) $order->total_idr > $plafon) {
                $blocked[] = ['po_code' => $order->po_code, 'reason' => "Melebihi plafon PO Rp {$plafon}"];
                continue;
            }

            $order->update([
                'status' => 'dispatched',
                'approved_by_owner' => $actorUserId,
                'approved_at' => now(),
                'notes' => trim(($order->notes ? $order->notes."\n" : '').($note ?? 'Dieksekusi oleh NVIDIA Agentic AI')),
            ]);

            $dispatched[] = $order->po_code;

            AgentAuditLog::create([
                'tool_name' => 'dispatch_draft_supplier_orders',
                'actor_type' => 'owner',
                'actor_id' => $actorUserId,
                'tier' => 3,
                'status' => 'executed',
                'input_summary' => ['order_id' => $order->id, 'po_code' => $order->po_code],
                'output_summary' => ['status' => 'dispatched'],
                'execution_ms' => 1,
                'created_at' => now(),
            ]);
        }

        return [
            'dispatched_count' => count($dispatched),
            'dispatched_po_numbers' => $dispatched,
            'blocked' => $blocked,
            'message' => count($dispatched) > 0
                ? count($dispatched).' PO berhasil dikirim ke mitra pemasok.'
                : 'Tidak ada draf PO yang memenuhi syarat untuk dikirim.',
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolApprovePartnershipAndLockRoom(array $args, ?int $actorUserId = null): array
    {
        $code = trim((string) ($args['inquiry_code'] ?? ''));
        $inquiry = PartnershipInquiry::query()->where('inquiry_code', $code)->first();

        if (! $inquiry) {
            return ['approved' => false, 'message' => "Proposal dengan kode '{$code}' tidak ditemukan."];
        }

        $inquiry->update(['status' => 'approved']);

        $lockedTable = null;
        if (! empty($args['lock_vip_room'])) {
            $vipTable = CafeTable::query()->where('area', 'meeting_corner')->orderByDesc('capacity')->first();
            if ($vipTable) {
                $date = $inquiry->requested_date?->toDateString() ?? now()->addDays(2)->toDateString();
                $startTime = (string) ($args['start_time'] ?? '18:00');
                $endTime = (string) ($args['end_time'] ?? '21:00');

                Reservation::create([
                    'booking_code' => 'RSV-'.strtoupper(Str::random(6)),
                    'table_id' => $vipTable->id,
                    'customer_name' => $inquiry->organization_name,
                    'contact' => $inquiry->contact_phone ?? $inquiry->contact_email ?? '-',
                    'party_size' => max(2, (int) $inquiry->guests_estimate),
                    'start_time' => Carbon::parse("{$date} {$startTime}", config('app.timezone')),
                    'end_time' => Carbon::parse("{$date} {$endTime}", config('app.timezone')),
                    'status' => 'confirmed',
                    'tier' => 3,
                    'is_vip' => true,
                    'notes' => "Dikunci otomatis oleh Agentic AI untuk {$inquiry->inquiry_code}",
                ]);
                $lockedTable = $vipTable->name;
            }
        }

        AgentAuditLog::create([
            'tool_name' => 'approve_partnership_and_lock_room',
            'actor_type' => 'owner',
            'actor_id' => $actorUserId,
            'tier' => 3,
            'status' => 'executed',
            'input_summary' => ['inquiry_code' => $code],
            'output_summary' => ['status' => 'approved', 'locked_table' => $lockedTable],
            'execution_ms' => 1,
            'created_at' => now(),
        ]);

        return [
            'approved' => true,
            'inquiry_code' => $inquiry->inquiry_code,
            'organization_name' => $inquiry->organization_name,
            'locked_table' => $lockedTable,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolCreatePromoProposal(array $args, ?int $actorUserId = null): array
    {
        $minMarginRule = BusinessRule::query()->where('key', 'min_promo_margin_pct')->first();
        $minMargin = (float) ($minMarginRule?->value['percentage'] ?? 35.0);
        $estimatedMargin = (float) ($args['estimated_margin_pct'] ?? 38.0);

        if ($estimatedMargin < $minMargin) {
            return [
                'created' => false,
                'reason' => "Estimasi margin {$estimatedMargin}% di bawah guardrail minimum {$minMargin}%.",
            ];
        }

        $proposal = AgentActionProposal::create([
            'proposal_code' => 'PRP-'.strtoupper(Str::random(6)),
            'proposal_type' => 'promo_bundling',
            'tier' => 2,
            'status' => 'pending_approval',
            'title' => (string) ($args['title'] ?? 'Promo Bundling Akhir Pekan BRISE'),
            'summary' => (string) ($args['summary'] ?? 'Draf promo bundling yang disusun oleh NVIDIA Agentic AI.'),
            'payload' => [
                'bundle_items' => $args['bundle_items'] ?? [],
                'promo_price_idr' => (int) ($args['promo_price_idr'] ?? 45000),
                'estimated_margin_pct' => $estimatedMargin,
            ],
            'confidence_level' => 'high_confidence',
        ]);

        return [
            'created' => true,
            'proposal_code' => $proposal->proposal_code,
            'title' => $proposal->title,
            'estimated_margin_pct' => $estimatedMargin,
            'status' => $proposal->status,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolDecidePromoProposal(array $args, ?int $actorUserId = null): array
    {
        $code = strtoupper(trim((string) ($args['proposal_code'] ?? '')));
        $decision = strtolower(trim((string) ($args['decision'] ?? 'approve')));
        $reason = isset($args['rejection_reason']) ? trim((string) $args['rejection_reason']) : null;

        $proposal = AgentActionProposal::query()->where('proposal_code', $code)->first();
        if (! $proposal) {
            return ['updated' => false, 'message' => "Proposal {$code} tidak ditemukan."];
        }

        if ($proposal->status !== AgentActionProposal::STATUS_PENDING_APPROVAL) {
            return ['updated' => false, 'message' => "Proposal {$code} sudah berstatus {$proposal->status}."];
        }

        if ($decision === 'reject') {
            $proposal->update([
                'status' => AgentActionProposal::STATUS_REJECTED,
                'rejection_reason' => $reason ?: 'Ditolak oleh Pemilik melalui AI Command Center.',
                'decided_by' => $actorUserId,
                'decided_at' => now(),
            ]);
        } else {
            $proposal->update([
                'status' => AgentActionProposal::STATUS_EXECUTED,
                'decided_by' => $actorUserId,
                'decided_at' => now(),
                'executed_at' => now(),
            ]);
        }

        AgentAuditLog::create([
            'tool_name' => 'decide_promo_proposal',
            'actor_type' => 'owner',
            'actor_id' => $actorUserId,
            'tier' => $proposal->tier ?? 2,
            'status' => $decision === 'reject' ? 'rejected' : 'executed',
            'input_summary' => ['proposal_code' => $code, 'decision' => $decision],
            'output_summary' => ['status' => $proposal->status, 'title' => $proposal->title],
            'execution_ms' => 1,
            'created_at' => now(),
        ]);

        return [
            'updated' => true,
            'proposal_code' => $proposal->proposal_code,
            'title' => $proposal->title,
            'status' => $proposal->status,
            'message' => $decision === 'reject'
                ? "Proposal {$proposal->proposal_code} berhasil ditolak."
                : "Proposal {$proposal->proposal_code} ({$proposal->title}) berhasil disetujui dan diaktifkan.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toolTriggerSupplyChainScan(?int $actorUserId = null): array
    {
        $critical = Ingredient::query()
            ->whereColumn('current_stock', '<=', 'reorder_point')
            ->get();

        $latestRun = ForecastRun::latest('run_at')->first();
        $alertsCreated = 0;

        if ($latestRun !== null) {
            DB::transaction(function () use ($critical, $latestRun, &$alertsCreated): void {
                foreach ($critical as $ingredient) {
                    $exists = StockAlert::query()
                        ->where('ingredient_id', $ingredient->id)
                        ->whereIn('status', [StockAlert::STATUS_NOTIFIED_OWNER, StockAlert::STATUS_PO_DISPATCHED])
                        ->exists();

                    if (! $exists) {
                        $deficit = max(1.0, ((float) $ingredient->reorder_point * 2.0) - (float) $ingredient->current_stock);
                        StockAlert::create([
                            'alert_code' => 'ALT-'.strtoupper(Str::random(6)),
                            'forecast_run_id' => $latestRun->id,
                            'ingredient_id' => $ingredient->id,
                            'projected_demand_30d' => round($deficit * 1.5, 3),
                            'projected_demand_q90' => round($deficit * 1.8, 3),
                            'current_stock_snapshot' => $ingredient->current_stock,
                            'rop_suggested' => $ingredient->reorder_point,
                            'recommended_order_qty' => round($deficit, 3),
                            'severity' => (float) $ingredient->current_stock <= ((float) $ingredient->reorder_point * 0.5) ? 'critical' : 'warning',
                            'status' => StockAlert::STATUS_NOTIFIED_OWNER,
                            'notified_owner_at' => now(),
                        ]);
                        $alertsCreated++;
                    }
                }
            });
        }

        return [
            'critical_ingredients_found' => $critical->count(),
            'critical_items' => $critical->map(fn (Ingredient $i): array => [
                'sku' => $i->sku,
                'name' => $i->name,
                'current_stock' => (float) $i->current_stock,
                'reorder_point' => (float) $i->reorder_point,
                'unit' => $i->unit,
            ])->all(),
            'alerts_created' => $alertsCreated,
            'orders_created' => 0,
            'orders_auto_dispatched' => 0,
            'message' => $latestRun !== null
                ? "Scan selesai: {$critical->count()} bahan baku di bawah ROP, {$alertsCreated} alert baru dibuat."
                : "Scan selesai: ditemukan {$critical->count()} bahan baku di bawah ROP (belum ada hasil run N-HiTS untuk membuat alert otomatis).",
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $executedActions
     */
    private function inferIntentFromTools(array $executedActions): string
    {
        $tools = array_column($executedActions, 'tool');
        if (in_array('dispatch_draft_supplier_orders', $tools, true)) {
            return 'dispatch_supplier_po';
        }
        if (in_array('approve_partnership_and_lock_room', $tools, true)) {
            return 'approve_partnership';
        }
        if (in_array('create_promo_proposal', $tools, true)) {
            return 'create_promo_bundling';
        }
        if (in_array('trigger_supply_chain_scan', $tools, true)) {
            return 'supply_chain_scan';
        }
        if (in_array('get_business_summary', $tools, true) || in_array('check_inventory_and_alerts', $tools, true)) {
            return 'business_intelligence_summary';
        }

        return 'general_executive';
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $result
     */
    private function formatToolStepLabel(string $name, array $args, array $result): string
    {
        if ($name === 'ask_owner_clarification') {
            return '[Klarifikasi] Menyiapkan pertanyaan konfirmasi untuk Pemilik';
        }
        if ($name === 'recommend_next_actions') {
            $count = (int) ($result['count'] ?? 0);

            return "[Rekomendasi] Menyiapkan {$count} saran aksi lanjutan";
        }

        $writeTools = ['dispatch_draft_supplier_orders', 'approve_partnership_and_lock_room', 'create_promo_proposal', 'decide_promo_proposal', 'trigger_supply_chain_scan'];
        $prefix = in_array($name, $writeTools, true) ? '[Tangan]' : '[Mata]';
        $summary = isset($result['message']) ? ' -> '.$result['message'] : '';

        return "{$prefix} {$name}()".$summary;
    }

    /**
     * Strip decorative emojis/pictographs for clean Claude-style editorial prose.
     */
    private function sanitizeEditorialReply(string $text): string
    {
        $cleaned = preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $text) ?? $text;

        return trim(preg_replace('/[ \t]{2,}/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonObject(string $content): array
    {
        $cleaned = trim($content);
        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/s', $cleaned, $m)) {
            $cleaned = $m[1];
        } elseif (preg_match('/(\{.*\})/s', $cleaned, $m)) {
            $cleaned = $m[1];
        }

        $decoded = json_decode($cleaned, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string, mixed> */
    private function toolSchemaGetBusinessSummary(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'get_business_summary',
                'description' => 'Membaca ringkasan kondisi bisnis BRISE: omzet 14 hari, jumlah transaksi, stok kritis, alert aktif, draf PO, dan proposal kemitraan pending.',
                'parameters' => ['type' => 'object', 'properties' => (object) []],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaCheckInventoryAndAlerts(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'check_inventory_and_alerts',
                'description' => 'Membaca daftar bahan baku yang stoknya berada di bawah Reorder Point (ROP) beserta alert stok terbaru.',
                'parameters' => ['type' => 'object', 'properties' => (object) []],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaListSupplierOrders(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'list_supplier_orders',
                'description' => 'Membaca daftar Purchase Order (PO) ke mitra pemasok. Opsional filter berdasarkan status (draft, dispatched, confirmed).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'description' => 'Filter status PO: draft, dispatched, atau kosong untuk semua.'],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaListPendingPartnerships(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'list_pending_partnerships',
                'description' => 'Membaca daftar pengajuan kerja sama/kemitraan yang masih menunggu persetujuan.',
                'parameters' => ['type' => 'object', 'properties' => (object) []],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaListActiveMenus(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'list_active_menus',
                'description' => 'Membaca katalog produk/menu tersedia di BRISE (SKU, nama, kategori, harga jual, HPP, margin, deskripsi). Kosongkan semua parameter untuk mengambil seluruh daftar produk.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'category' => ['type' => 'string', 'description' => 'Filter kategori opsional (misal: coffee, pastry, non_coffee).'],
                        'max_price_idr' => ['type' => 'integer', 'description' => 'Batas harga maksimal dalam Rupiah.'],
                        'keyword' => ['type' => 'string', 'description' => 'Kata kunci nama/deskripsi menu.'],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaGetBusinessRules(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'get_business_rules',
                'description' => 'Membaca aturan bisnis & guardrail aktif (plafon PO, margin minimum promo, batas booking otomatis).',
                'parameters' => ['type' => 'object', 'properties' => (object) []],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaCheckTableAvailability(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'check_table_availability',
                'description' => 'Mengecek meja atau Meeting Corner yang tersedia di database pada tanggal, jam, dan jumlah tamu tertentu.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'description' => 'Tanggal format YYYY-MM-DD.'],
                        'time' => ['type' => 'string', 'description' => 'Jam format HH:MM (WIB).'],
                        'party_size' => ['type' => 'integer', 'description' => 'Jumlah tamu.'],
                        'area' => ['type' => 'string', 'description' => 'Area opsional: indoor, outdoor, atau meeting_corner.'],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaDispatchDraftSupplierOrders(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'dispatch_draft_supplier_orders',
                'description' => 'Mengeksekusi dan mengirim draf PO ke mitra pemasok dengan validasi guardrail plafon PO.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'order_ids' => [
                            'type' => 'array',
                            'items' => ['type' => 'integer'],
                            'description' => 'Daftar ID PO yang akan dikirim. Kosongkan untuk mengirim semua draf PO yang valid.',
                        ],
                        'note' => ['type' => 'string', 'description' => 'Catatan tambahan untuk mitra pemasok.'],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaApprovePartnershipAndLockRoom(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'approve_partnership_and_lock_room',
                'description' => 'Menyetujui proposal kerja sama berdasarkan inquiry_code dan opsional mengunci Meeting Corner VIP.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'inquiry_code' => ['type' => 'string', 'description' => 'Kode proposal, misal PRT-XXXX.'],
                        'lock_vip_room' => ['type' => 'boolean', 'description' => 'True jika ingin sekalian mengunci Meeting Corner VIP.'],
                        'start_time' => ['type' => 'string', 'description' => 'Jam mulai format HH:MM (default 18:00).'],
                        'end_time' => ['type' => 'string', 'description' => 'Jam selesai format HH:MM (default 21:00).'],
                    ],
                    'required' => ['inquiry_code'],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaCreatePromoProposal(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'create_promo_proposal',
                'description' => 'Membuat draf proposal promo/bundling baru di database dengan validasi guardrail min_promo_margin_pct.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Judul promo bundling.'],
                        'summary' => ['type' => 'string', 'description' => 'Ringkasan promo.'],
                        'bundle_items' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Daftar nama menu dalam bundling.'],
                        'promo_price_idr' => ['type' => 'integer', 'description' => 'Harga paket promo dalam Rupiah.'],
                        'estimated_margin_pct' => ['type' => 'number', 'description' => 'Estimasi margin kotor dalam persen.'],
                    ],
                    'required' => ['title', 'estimated_margin_pct'],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaDecidePromoProposal(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'decide_promo_proposal',
                'description' => 'Menyetujui (approve) atau menolak (reject) proposal promo AI yang berstatus pending_approval berdasarkan proposal_code (misal PRP-XXXX).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'proposal_code' => ['type' => 'string', 'description' => 'Kode proposal, misal PRP-MANHJQ.'],
                        'decision' => ['type' => 'string', 'enum' => ['approve', 'reject'], 'description' => 'Keputusan Pemilik: approve atau reject.'],
                        'rejection_reason' => ['type' => 'string', 'description' => 'Alasan penolakan jika decision=reject.'],
                    ],
                    'required' => ['proposal_code', 'decision'],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaTriggerSupplyChainScan(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'trigger_supply_chain_scan',
                'description' => 'Memindai seluruh stok bahan baku di bawah ROP dan membuat StockAlert baru di database.',
                'parameters' => ['type' => 'object', 'properties' => (object) []],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaAskOwnerClarification(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'ask_owner_clarification',
                'description' => 'Menanyakan klarifikasi atau konfirmasi terstruktur ke Pemilik sebelum mengeksekusi aksi jika parameter masih ambigu atau berisiko.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'question' => ['type' => 'string', 'description' => 'Pertanyaan klarifikasi singkat dalam bahasa Indonesia.'],
                        'context' => ['type' => 'string', 'description' => 'Alasan singkat kenapa klarifikasi dibutuhkan.'],
                        'options' => [
                            'type' => 'array',
                            'description' => '2 sampai 4 opsi jawaban yang bisa langsung diklik Pemilik.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'label' => ['type' => 'string', 'description' => 'Teks tombol pilihan singkat.'],
                                    'command' => ['type' => 'string', 'description' => 'Instruksi lengkap yang dikirim jika Pemilik memilih opsi ini.'],
                                    'recommended' => ['type' => 'boolean', 'description' => 'True jika ini opsi yang paling direkomendasikan.'],
                                ],
                                'required' => ['label', 'command'],
                            ],
                        ],
                    ],
                    'required' => ['question', 'options'],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function toolSchemaRecommendNextActions(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'recommend_next_actions',
                'description' => 'Memberikan 1 sampai 3 kartu rekomendasi aksi lanjutan yang bisa dieksekusi 1 klik oleh Pemilik berdasarkan hasil analisis.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'actions' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'title' => ['type' => 'string', 'description' => 'Judul singkat aksi (3-6 kata).'],
                                    'description' => ['type' => 'string', 'description' => 'Manfaat/dampak bisnis singkat dalam 1 kalimat.'],
                                    'command' => ['type' => 'string', 'description' => 'Perintah lengkap yang akan dikirim ke agen saat Pemilik klik Jalankan.'],
                                    'priority' => ['type' => 'string', 'enum' => ['high', 'medium', 'low'], 'description' => 'Tingkat prioritas aksi.'],
                                ],
                                'required' => ['title', 'description', 'command'],
                            ],
                        ],
                    ],
                    'required' => ['actions'],
                ],
            ],
        ];
    }
}
