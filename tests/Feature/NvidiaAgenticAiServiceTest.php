<?php

namespace Tests\Feature;

use App\Services\AI\NvidiaAgenticAiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NvidiaAgenticAiServiceTest extends TestCase
{
    use RefreshDatabase;
    public function test_executes_openai_compatible_nvidia_nemotron_tool_calling_loop(): void
    {
        config()->set('services.nvidia.base_url', 'https://integrate.api.nvidia.com/v1');
        config()->set('services.nvidia.api_key', 'test-dummy-nvidia-key');
        config()->set('services.nvidia.model', 'nvidia/nemotron-3-ultra-550b-a55b');
        config()->set('services.nvidia.enable_thinking', true);

        $callCount = 0;

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => function ($request) use (&$callCount) {
                $callCount++;
                $data = $request->data();

                $this->assertSame('nvidia/nemotron-3-ultra-550b-a55b', $data['model']);
                $this->assertTrue($data['chat_template_kwargs']['enable_thinking']);
                $this->assertNotEmpty($data['tools']);

                if ($callCount === 1) {
                    return Http::response([
                        'choices' => [[
                            'message' => [
                                'role' => 'assistant',
                                'content' => null,
                                'reasoning_content' => 'Perlu membaca ringkasan bisnis dan aturan terlebih dahulu.',
                                'tool_calls' => [[
                                    'id' => 'call_summary_1',
                                    'type' => 'function',
                                    'function' => [
                                        'name' => 'get_business_summary',
                                        'arguments' => '{}',
                                    ],
                                ]],
                            ],
                        ]],
                    ], 200);
                }

                return Http::response([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Ringkasan bisnis berhasil dibaca dari database BRISE.',
                        ],
                    ]],
                ], 200);
            },
        ]);

        $service = new NvidiaAgenticAiService;
        $result = $service->executeOwnerCommand(1, 'Tampilkan ringkasan kondisi bisnis saat ini');

        $this->assertTrue($result['ai_connected']);
        $this->assertSame('completed', $result['status']);
        $this->assertSame('business_intelligence_summary', $result['intent']);
        $this->assertSame(2, $callCount);
        $this->assertContains('[Mata] get_business_summary()', $result['tool_steps']);
        $this->assertStringContainsString('Ringkasan bisnis berhasil dibaca', $result['reply_text']);
    }

    public function test_auto_compacts_long_history_when_exceeding_context_quota(): void
    {
        config()->set('services.nvidia.base_url', 'https://integrate.api.nvidia.com/v1');
        config()->set('services.nvidia.api_key', 'test-dummy-nvidia-key');
        config()->set('services.nvidia.model', 'nvidia/nemotron-3.5-super-vl-120b-a12b');
        config()->set('services.nvidia.fallback_models', ['nvidia/nemotron-3.5-lightning-30b-a3b']);
        config()->set('services.nvidia.context_window', 4096);
        config()->set('services.nvidia.max_tokens', 1024);
        config()->set('services.nvidia.compact_threshold_pct', 60);

        $seenCheckpoint = false;

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => function ($request) use (&$seenCheckpoint) {
                $data = $request->data();
                $firstSys = (string) ($data['messages'][0]['content'] ?? '');

                // Compaction sub-call
                if (str_contains($firstSys, 'Kompres riwayat percakapan bisnis')) {
                    return Http::response([
                        'choices' => [[
                            'message' => [
                                'role' => 'assistant',
                                'content' => '- Proposal PRP-9YGL5E disiapkan dengan margin 55,01% dan harga Rp 39.000.',
                            ],
                        ]],
                    ], 200);
                }

                // Main agent call must include the compressed memory checkpoint
                foreach ($data['messages'] as $msg) {
                    if (is_string($msg['content'] ?? null) && str_contains($msg['content'], '[MEMORI PERCAKAPAN TERKOMPRESI')) {
                        $seenCheckpoint = true;
                    }
                }

                return Http::response([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Proposal PRP-9YGL5E tetap tercatat dengan margin 55,01%.',
                        ],
                    ]],
                    'usage' => ['prompt_tokens' => 950, 'completion_tokens' => 30, 'total_tokens' => 980],
                ], 200);
            },
        ]);

        $longChunk = str_repeat('Analisis penjualan historis dan stok bahan baku BRISE Jember Rp 28.439.000. ', 80);
        $history = [
            ['role' => 'user', 'content' => 'Sesi 1: '.$longChunk],
            ['role' => 'assistant', 'content' => 'Hasil 1 PRP-9YGL5E margin 55,01%: '.$longChunk],
            ['role' => 'user', 'content' => 'Sesi 2: '.$longChunk],
            ['role' => 'assistant', 'content' => 'Hasil 2: '.$longChunk],
            ['role' => 'user', 'content' => 'Sesi 3 singkat'],
            ['role' => 'assistant', 'content' => 'Hasil 3 singkat'],
            ['role' => 'user', 'content' => 'Sesi 4 singkat'],
            ['role' => 'assistant', 'content' => 'Hasil 4 singkat'],
        ];

        $service = new NvidiaAgenticAiService;
        $result = $service->executeOwnerCommand(1, 'Berapa margin PRP-9YGL5E tadi?', [
            'thread_id' => 'thr-compact-test',
            'history' => $history,
        ]);

        $this->assertTrue($result['ai_connected']);
        $this->assertTrue($seenCheckpoint);
        $this->assertTrue($result['execution_result']['context_stats']['compacted']);
        $this->assertSame(4096, $result['execution_result']['context_stats']['context_window']);
        $this->assertStringContainsString('55,01%', $result['reply_text']);
    }
}
