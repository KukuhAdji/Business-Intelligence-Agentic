<?php

namespace Tests\Feature;

use App\Contracts\AiServiceInterface;
use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\AgentMemory;
use App\Models\BusinessRule;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class StageThreeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private AgentActionProposal $poProposal;

    private AgentActionProposal $promoProposal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create([
            'name' => 'Raka Owner',
            'email' => 'owner@brise.id',
            'role' => User::ROLE_OWNER,
        ]);

        $this->manager = User::factory()->create([
            'name' => 'Nadia Manager',
            'email' => 'manager@brise.id',
            'role' => User::ROLE_STORE_MANAGER,
        ]);

        BusinessRule::create([
            'key' => 'plafon_po_idr',
            'label' => 'Plafon PO',
            'value' => ['amount' => 15000000],
            'value_type' => 'integer',
        ]);

        BusinessRule::create([
            'key' => 'min_promo_margin_pct',
            'label' => 'Margin Promo Min',
            'value' => ['percentage' => 35.0],
            'value_type' => 'decimal',
        ]);

        $supplier = Supplier::create([
            'code' => 'SUP-02',
            'name' => 'Susu Segar Nusantara',
            'contact_name' => 'Budi Santoso',
            'phone' => '081234567890',
            'lead_time_days' => 1,
            'is_active' => true,
        ]);

        Ingredient::create([
            'sku' => 'ING-MLK-03',
            'name' => 'Susu Segar Pasteurisasi',
            'unit' => 'ml',
            'current_stock' => 11500,
            'reorder_point' => 15000,
            'unit_cost_idr' => 22,
            'category' => 'perishable',
            'preferred_supplier_id' => $supplier->id,
            'is_active' => true,
        ]);

        $this->poProposal = AgentActionProposal::create([
            'proposal_code' => 'PRP-TEST-PO-001',
            'proposal_type' => 'po',
            'tier' => 3,
            'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
            'title' => 'Penerbitan PO Susu Segar Pasteurisasi',
            'summary' => 'Stok di bawah ROP.',
            'payload' => [
                'supplier_id' => $supplier->id,
                'supplier_name' => $supplier->name,
                'items' => [
                    [
                        'ingredient_sku' => 'ING-MLK-03',
                        'ingredient_name' => 'Susu Segar Pasteurisasi',
                        'quantity' => 30000,
                        'unit' => 'ml',
                        'unit_cost_idr' => 22,
                        'subtotal_idr' => 660000,
                    ],
                ],
                'total_idr' => 660000,
            ],
            'confidence_level' => 'low_confidence',
            'is_escalated_by_gate' => true,
            'ai_proposal_ref' => 'ai-test-po-001',
            'latency_ms' => 420,
        ]);

        $this->promoProposal = AgentActionProposal::create([
            'proposal_code' => 'PRP-TEST-PRM-002',
            'proposal_type' => 'promo',
            'tier' => 2,
            'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
            'title' => 'Draf Promo Bundling Pagi',
            'summary' => 'Bundling croissant dan americano.',
            'payload' => [
                'promo_name' => 'Morning Bundling',
                'bundle_price_idr' => 35000,
                'estimated_margin_pct' => 52.5,
            ],
            'confidence_level' => 'high_confidence',
            'is_escalated_by_gate' => false,
            'ai_proposal_ref' => 'ai-test-promo-002',
            'latency_ms' => 310,
        ]);
    }

    public function test_guest_cannot_access_approvals_or_audit_logs(): void
    {
        $this->get(route('approvals.index'))->assertRedirect(route('login'));
        $this->post(route('approvals.scan'))->assertRedirect(route('login'));
        $this->get(route('audit-logs.index'))->assertRedirect(route('login'));
    }

    public function test_approvals_page_renders_unified_queue_and_filters(): void
    {
        $this->actingAs($this->owner)
            ->get(route('approvals.index', ['type' => 'po', 'confidence' => 'low_confidence']))
            ->assertOk()
            ->assertSee('PRP-TEST-PO-001')
            ->assertSee('Low Confidence (Gate)')
            ->assertDontSee('PRP-TEST-PRM-002');
    }

    public function test_store_manager_is_blocked_with_403_on_tier_3_hard_gate_actions(): void
    {
        $this->actingAs($this->manager)
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertSee('Memerlukan Persetujuan Owner');

        $this->actingAs($this->manager)
            ->post(route('approvals.approve', $this->poProposal))
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->patch(route('approvals.edit-approve', $this->poProposal), [
                'quantities' => [0 => 20000],
            ])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->post(route('approvals.reject', $this->poProposal), [
                'rejection_reason' => 'Ditolak oleh manager seharusnya 403.',
            ])
            ->assertForbidden();

        $this->assertSame(
            AgentActionProposal::STATUS_PENDING_APPROVAL,
            $this->poProposal->fresh()->status
        );
    }

    public function test_store_manager_can_approve_tier_2_promo_and_guardrail_enforces_min_margin(): void
    {
        // Below min_promo_margin_pct (35%) must be rejected by server-side guardrail
        $this->actingAs($this->manager)
            ->patch(route('approvals.edit-approve', $this->promoProposal), [
                'bundle_price_idr' => 25000,
                'estimated_margin_pct' => 20.0,
            ])
            ->assertSessionHasErrors('min_promo_margin_pct');

        $this->assertDatabaseHas('agent_audit_logs', [
            'tool_name' => 'proposal_decision_edit_approve',
            'status' => 'blocked',
        ]);

        // Valid Tier 2 approval by Store Manager
        $this->actingAs($this->manager)
            ->post(route('approvals.approve', $this->promoProposal))
            ->assertRedirect();

        $this->assertSame(
            AgentActionProposal::STATUS_EXECUTED,
            $this->promoProposal->fresh()->status
        );
    }

    public function test_owner_can_approve_tier_3_po_and_view_printable_po(): void
    {
        $this->actingAs($this->owner)
            ->post(route('approvals.approve', $this->poProposal))
            ->assertRedirect();

        $fresh = $this->poProposal->fresh();
        $this->assertSame(AgentActionProposal::STATUS_EXECUTED, $fresh->status);
        $this->assertSame($this->owner->id, $fresh->decided_by);

        $this->assertDatabaseHas('agent_audit_logs', [
            'tool_name' => 'proposal_decision_approve',
            'actor_type' => 'user',
            'actor_id' => $this->owner->id,
            'tier' => 3,
            'status' => 'success',
        ]);

        $this->actingAs($this->owner)
            ->get(route('approvals.po-print', $fresh))
            ->assertOk()
            ->assertSee('PRP-TEST-PO-001')
            ->assertSee('Susu Segar Nusantara')
            ->assertSee('660.000');
    }

    public function test_owner_edit_and_approve_po_recalculates_total_and_enforces_plafon(): void
    {
        // Quantity 1,000,000 * 22 = 22,000,000 > plafon_po_idr (15,000,000) -> blocked
        $this->actingAs($this->owner)
            ->patch(route('approvals.edit-approve', $this->poProposal), [
                'quantities' => [0 => 1000000],
            ])
            ->assertSessionHasErrors('plafon_po_idr');

        // Valid quantity: 40,000 * 22 = 880,000
        $this->actingAs($this->owner)
            ->patch(route('approvals.edit-approve', $this->poProposal), [
                'quantities' => [0 => 40000],
                'notes' => 'Tambah stok untuk akhir pekan.',
            ])
            ->assertRedirect();

        $fresh = $this->poProposal->fresh();
        $this->assertSame(AgentActionProposal::STATUS_EXECUTED, $fresh->status);
        $this->assertSame(880000, $fresh->edited_payload['total_idr']);
        $this->assertSame(40000, $fresh->edited_payload['items'][0]['quantity']);
    }

    public function test_reject_requires_reason(): void
    {
        $this->actingAs($this->owner)
            ->post(route('approvals.reject', $this->poProposal), [
                'rejection_reason' => '',
            ])
            ->assertSessionHasErrors('rejection_reason');
    }

    public function test_reject_saves_to_agent_memories_and_notifies_ai_service(): void
    {
        $mockAi = Mockery::mock(AiServiceInterface::class);
        $mockAi->shouldReceive('healthCheck')->andReturn([
            'ai_connected' => true,
            'driver' => 'mock',
            'status' => 'healthy',
            'message' => 'OK',
        ]);
        $mockAi->shouldReceive('resumeProposalDecision')
            ->once()
            ->with(
                'ai-test-po-001',
                'reject',
                null,
                'Harga pemasok sedang naik, tunda PO minggu depan.',
                $this->owner->id
            )
            ->andReturn([
                'ai_connected' => true,
                'resumed_status' => 'rejected',
            ]);
        $this->app->instance(AiServiceInterface::class, $mockAi);

        $this->actingAs($this->owner)
            ->post(route('approvals.reject', $this->poProposal), [
                'rejection_reason' => 'Harga pemasok sedang naik, tunda PO minggu depan.',
            ])
            ->assertRedirect();

        $this->assertSame(AgentActionProposal::STATUS_REJECTED, $this->poProposal->fresh()->status);

        $this->assertDatabaseHas('agent_memories', [
            'category' => 'rejection_reason',
            'reference_type' => 'agent_action_proposal',
            'reference_id' => $this->poProposal->id,
            'content' => 'Harga pemasok sedang naik, tunda PO minggu depan.',
            'created_by' => $this->owner->id,
        ]);
    }

    public function test_proactive_ops_scan_creates_proposals_and_logs_audit(): void
    {
        MenuItem::create([
            'sku' => 'MNU-12',
            'name' => 'Butter Croissant',
            'category' => 'pastry',
            'price_idr' => 24000,
            'cost_idr' => 9500,
            'margin_pct' => 60.42,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner)
            ->post(route('approvals.scan'))
            ->assertRedirect(route('approvals.index', ['status' => 'pending_approval']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('agent_audit_logs', [
            'tool_name' => 'proactive_ops_scanner',
            'actor_type' => 'agent',
            'status' => 'success',
        ]);
    }

    public function test_proactive_ops_scan_handles_offline_ai_gracefully(): void
    {
        $mockAi = Mockery::mock(AiServiceInterface::class);
        $mockAi->shouldReceive('healthCheck')->andReturn([
            'ai_connected' => false,
            'driver' => 'http',
            'status' => 'offline',
            'message' => 'Offline',
        ]);
        $mockAi->shouldReceive('runProactiveOpsCheck')
            ->once()
            ->andThrow(new RuntimeException('FastAPI timeout'));
        $this->app->instance(AiServiceInterface::class, $mockAi);

        $this->actingAs($this->owner)
            ->post(route('approvals.scan'))
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('agent_audit_logs', [
            'tool_name' => 'proactive_ops_scanner',
            'status' => 'failed',
        ]);
    }

    public function test_audit_logs_page_renders_readonly_and_filters_correctly(): void
    {
        AgentAuditLog::create([
            'tool_name' => 'inventory_rop_scanner',
            'actor_type' => 'agent',
            'actor_id' => null,
            'tier' => 1,
            'input_summary' => ['scope' => 'all'],
            'output_summary' => ['below_rop_count' => 1],
            'status' => 'success',
            'execution_ms' => 145,
            'created_at' => now(),
        ]);

        AgentAuditLog::create([
            'tool_name' => 'proposal_decision_reject',
            'actor_type' => 'user',
            'actor_id' => $this->owner->id,
            'tier' => 3,
            'input_summary' => ['proposal_code' => 'PRP-TEST-PO-001'],
            'output_summary' => ['status' => 'rejected'],
            'status' => 'blocked',
            'execution_ms' => 75,
            'created_at' => now(),
        ]);

        $this->actingAs($this->manager)
            ->get(route('audit-logs.index', ['actor_type' => 'agent', 'status' => 'success']))
            ->assertOk()
            ->assertSee('Mode Hanya Baca (Immutable)')
            ->assertSee('inventory_rop_scanner')
            ->assertSee('SLA &lt; 60d', false)
            ->assertDontSee('PRP-TEST-PO-001');
    }
}
