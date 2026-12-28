<?php

namespace Tests\Feature;

use App\Contracts\AiServiceInterface;
use App\Models\ManagerChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ManagerAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_manager_assistant(): void
    {
        $this->get('/manager/asisten-ai')->assertRedirect('/login');
    }

    public function test_manager_can_open_assistant_and_cannot_access_owner_command_center(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->actingAs($manager)
            ->get('/manager/asisten-ai')
            ->assertOk()
            ->assertSee('Asisten AI Operasional')
            ->assertSee('Akses: Operasional (Read-Only)');

        $this->actingAs($manager)
            ->get('/owner/command-center')
            ->assertForbidden();
    }

    public function test_manager_chat_persists_thread_and_isolates_per_user(): void
    {
        $managerA = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $managerB = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $mockAi = Mockery::mock(AiServiceInterface::class);
        $mockAi->shouldReceive('healthCheck')->andReturn(['status' => 'online', 'model' => 'N-HiTS']);
        $mockAi->shouldReceive('executeManagerChat')
            ->once()
            ->withArgs(fn (int $id, string $msg): bool => $id === $managerA->id && str_contains($msg, 'stok kritis'))
            ->andReturn([
                'ai_connected' => true,
                'intent' => 'inventory_status',
                'status' => 'completed',
                'tool_steps' => ['[Mata] check_inventory_and_stock_alerts()'],
                'reply_text' => 'Terdapat 2 bahan baku di bawah ROP.',
                'thread_title' => 'Cek Stok Kritis Hari Ini',
                'execution_result' => ['role_scope' => 'manager_read_only'],
                'latency_ms' => 120,
            ]);
        $this->app->instance(AiServiceInterface::class, $mockAi);

        $response = $this->actingAs($managerA)
            ->postJson('/manager/asisten-ai/chat', [
                'message' => 'Cek stok kritis hari ini',
            ])
            ->assertOk()
            ->assertJsonPath('intent', 'inventory_status')
            ->assertJsonPath('execution_result.role_scope', 'manager_read_only');

        $threadId = $response->json('thread_id');
        $this->assertNotEmpty($threadId);

        // Manager B cannot rename or delete Manager A's thread.
        $this->actingAs($managerB)
            ->patchJson("/manager/asisten-ai/threads/{$threadId}", ['title' => 'Diubah'])
            ->assertOk();

        $this->assertSame(
            'Cek Stok Kritis Hari Ini',
            ManagerChatSession::where('thread_id', $threadId)->value('thread_title'),
        );

        $this->actingAs($managerB)
            ->deleteJson("/manager/asisten-ai/threads/{$threadId}")
            ->assertOk();

        $this->assertSame(1, ManagerChatSession::where('thread_id', $threadId)->count());
    }
}
