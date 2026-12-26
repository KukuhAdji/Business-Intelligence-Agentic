<?php

namespace Tests\Feature;

use App\Models\AgentActionProposal;
use App\Models\OwnerCommandSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OwnerCommandCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create([
            'name' => 'Pemilik BRISE',
            'email' => 'owner@brise-jember.id',
            'role' => User::ROLE_OWNER,
        ]);

        $this->manager = User::factory()->create([
            'name' => 'Manajer BRISE',
            'email' => 'manager@brise-jember.id',
            'role' => User::ROLE_MANAGER,
        ]);
    }

    public function test_command_center_forwards_thread_history_to_fastapi_and_persists_ai_title(): void
    {
        $capturedPayloads = [];

        Http::fake([
            '*/api/v1/health' => Http::response(['status' => 'healthy', 'database_connected' => true], 200),
            '*/api/v1/owner/command' => function ($request) use (&$capturedPayloads) {
                $payload = $request->data();
                $capturedPayloads[] = $payload;

                return Http::response([
                    'intent' => 'business_intelligence_summary',
                    'status' => 'completed',
                    'thread_title' => 'Analisis Margin dan Stok',
                    'tool_steps' => ['[Mata] get_business_summary()'],
                    'reply_text' => 'Ringkasan margin kotor dan stok telah dibaca dari FastAPI.',
                    'execution_result' => [
                        'model' => 'nvidia/nemotron-3.5-super-vl-120b-a12b',
                        'reasoning' => 'Memeriksa omzet 30 hari dan stok kritis.',
                        'tools_called' => ['get_business_summary'],
                        'clarification' => null,
                        'recommended_actions' => [
                            [
                                'title' => 'Pindai Stok Kritis',
                                'description' => 'Evaluasi ulang alert stok bahan baku.',
                                'command' => 'Pindai stok kritis sekarang',
                                'priority' => 'high',
                            ],
                        ],
                        'context_stats' => [
                            'prompt_tokens' => 840,
                            'completion_tokens' => 110,
                            'total_tokens' => 950,
                            'context_window' => 262144,
                            'usage_pct' => 0.4,
                            'compacted' => false,
                        ],
                    ],
                ], 200);
            },
        ]);

        // First turn creates a new thread and requests an AI-generated title from FastAPI.
        $first = $this->actingAs($this->owner)
            ->postJson(route('owner.command-center.execute'), [
                'command' => 'Tampilkan ringkasan kondisi bisnis saat ini',
            ])
            ->assertOk()
            ->assertJsonPath('ai_connected', true)
            ->assertJsonPath('thread_title', 'Analisis Margin dan Stok')
            ->assertJsonPath('execution_result.context_stats.context_window', 262144);

        $threadId = (string) $first->json('thread_id');
        $this->assertNotSame('', $threadId);
        $this->assertTrue($capturedPayloads[0]['context']['generate_title']);
        $this->assertSame([], $capturedPayloads[0]['context']['history']);

        // Second turn in the same thread sends prior conversation history to FastAPI.
        $this->actingAs($this->owner)
            ->postJson(route('owner.command-center.execute'), [
                'command' => 'Lanjutkan dengan detail stok kritis',
                'thread_id' => $threadId,
            ])
            ->assertOk()
            ->assertJsonPath('thread_id', $threadId)
            ->assertJsonPath('thread_title', 'Analisis Margin dan Stok');

        $this->assertFalse($capturedPayloads[1]['context']['generate_title']);
        $this->assertCount(2, $capturedPayloads[1]['context']['history']);
        $this->assertSame('user', $capturedPayloads[1]['context']['history'][0]['role']);
        $this->assertSame('assistant', $capturedPayloads[1]['context']['history'][1]['role']);

        // Owner can rename and delete the thread.
        $this->actingAs($this->owner)
            ->patchJson(route('owner.command-center.threads.rename', ['threadId' => $threadId]), [
                'title' => 'Evaluasi Harian BRISE',
            ])
            ->assertOk()
            ->assertJsonPath('title', 'Evaluasi Harian BRISE');

        $this->assertDatabaseHas('owner_command_sessions', [
            'thread_id' => $threadId,
            'thread_title' => 'Evaluasi Harian BRISE',
        ]);

        $this->actingAs($this->owner)
            ->deleteJson(route('owner.command-center.threads.delete', ['threadId' => $threadId]))
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertSame(0, OwnerCommandSession::where('thread_id', $threadId)->count());
    }

    public function test_owner_can_decide_ai_proposal_and_manager_is_forbidden(): void
    {
        Http::fake([
            '*/api/v1/proposals/resume' => Http::response([
                'resumed_status' => 'executed',
                'memory_recorded' => true,
            ], 200),
        ]);

        $proposal = AgentActionProposal::create([
            'proposal_code' => 'PRP-TEST01',
            'proposal_type' => 'promo_bundling',
            'tier' => 2,
            'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
            'title' => 'Promo Akhir Pekan Kopi & Croissant',
            'summary' => 'Margin 42%',
            'payload' => ['promo_price_idr' => 45000, 'estimated_margin_pct' => 42.0],
            'confidence_level' => 'high_confidence',
            'ai_proposal_ref' => 'ai-prp-test01',
        ]);

        $this->actingAs($this->manager)
            ->postJson(route('owner.command-center.proposals.decide', $proposal), [
                'decision' => 'approve',
            ])
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->postJson(route('owner.command-center.proposals.decide', $proposal), [
                'decision' => 'reject',
                'rejection_reason' => 'Stok croissant terbatas minggu ini.',
            ])
            ->assertOk()
            ->assertJsonPath('status', AgentActionProposal::STATUS_REJECTED);

        $this->assertDatabaseHas('agent_memories', [
            'category' => 'rejection_reason',
            'content' => 'Stok croissant terbatas minggu ini.',
        ]);

        $this->assertDatabaseHas('agent_audit_logs', [
            'tool_name' => 'owner_proposal_decision',
            'actor_type' => 'user',
            'actor_id' => $this->owner->id,
            'status' => 'success',
        ]);
    }
}
