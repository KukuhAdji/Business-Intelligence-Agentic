<?php

namespace Tests\Feature;

use App\Contracts\AiServiceInterface;
use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\AgentMemory;
use App\Models\BusinessRule;
use App\Models\CafeTable;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ReservationBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Carbon\Carbon;
use Tests\TestCase;

class StageFiveTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private Supplier $supplier;

    private Ingredient $ingredient;

    private CafeTable $tableSmall;

    private CafeTable $tableMedium;

    private CafeTable $tableVip;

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

        BusinessRule::create([
            'key' => 'max_auto_party_size',
            'label' => 'Max Auto Party Size',
            'value' => ['guests' => 6],
            'value_type' => 'integer',
        ]);

        $this->supplier = Supplier::create([
            'code' => 'SUP-01',
            'name' => 'Kopi Nusantara Jaya',
            'contact_name' => 'Budi',
            'phone' => '081234567890',
            'lead_time_days' => 2,
            'is_active' => true,
        ]);

        $this->ingredient = Ingredient::create([
            'sku' => 'ING-BN-01',
            'name' => 'Biji Kopi Arabika Ijen',
            'unit' => 'gram',
            'current_stock' => 2000,
            'reorder_point' => 5000,
            'unit_cost_idr' => 250,
            'category' => 'beans',
            'preferred_supplier_id' => $this->supplier->id,
            'is_active' => true,
        ]);

        $this->tableSmall = CafeTable::create([
            'code' => 'IN-01',
            'name' => 'Indoor 01',
            'capacity' => 6,
            'area' => 'indoor',
            'status' => 'available',
        ]);

        $this->tableMedium = CafeTable::create([
            'code' => 'MC-01',
            'name' => 'Meeting Corner A',
            'capacity' => 15,
            'area' => 'meeting_corner',
            'status' => 'available',
        ]);

        $this->tableVip = CafeTable::create([
            'code' => 'MC-VIP',
            'name' => 'VIP Room',
            'capacity' => 20,
            'area' => 'meeting_corner',
            'status' => 'available',
        ]);
    }

    public function test_1_rbac_and_hard_gate_tier_3_enforced(): void
    {
        // Public user (unauthenticated) must be rejected on internal routes
        $internalGetRoutes = [
            '/dashboard',
            '/forecasts',
            '/approvals',
            '/partnerships',
            '/reservations',
            '/audit-logs',
            '/master/ingredients',
            '/master/business-rules',
        ];

        foreach ($internalGetRoutes as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }

        // Tier 3 PO Proposal
        $poProposal = AgentActionProposal::create([
            'proposal_code' => 'PRP-T5-PO-001',
            'proposal_type' => 'po',
            'tier' => 3,
            'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
            'title' => 'PO Biji Kopi Arabika Ijen',
            'summary' => 'Stok di bawah ROP.',
            'payload' => [
                'supplier_id' => $this->supplier->id,
                'supplier_name' => $this->supplier->name,
                'items' => [
                    [
                        'ingredient_sku' => $this->ingredient->sku,
                        'ingredient_name' => $this->ingredient->name,
                        'quantity' => 10000,
                        'unit' => 'gram',
                        'unit_cost_idr' => 250,
                        'subtotal_idr' => 2500000,
                    ],
                ],
                'total_idr' => 2500000,
            ],
            'confidence_level' => 'high_confidence',
            'is_escalated_by_gate' => false,
            'ai_proposal_ref' => 'ai-t5-po-001',
            'latency_ms' => 120,
        ]);

        // Tier 3 Partnership Inquiry
        $inquiry = PartnershipInquiry::create([
            'inquiry_code' => 'KMT-T5-001',
            'organization_name' => 'Komunitas Seduh Jember',
            'contact_name' => 'Andi',
            'contact_email' => 'andi@seduh.id',
            'contact_phone' => '081111222333',
            'event_title' => 'Workshop Manual Brew',
            'event_type' => 'workshop',
            'requested_date' => now()->addDays(7)->toDateString(),
            'guests_estimate' => 20,
            'budget_idr' => 3000000,
            'space_needs' => 'VIP Room',
            'revenue_share_scheme' => 'Min order Rp 150.000/org',
            'description' => 'Acara workshop kopi lokal.',
            'fit_score' => 88,
            'status' => 'pending_decision',
        ]);

        // Store Manager must receive 403 on Tier 3 Approve / Edit-Approve / Reject / Final Partnership Decision
        $this->actingAs($this->manager)
            ->post(route('approvals.approve', $poProposal))
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->patch(route('approvals.edit-approve', $poProposal), [
                'quantities' => [0 => 5000],
            ])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->post(route('approvals.reject', $poProposal), [
                'rejection_reason' => 'Ditolak oleh Store Manager',
            ])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->post(route('partnerships.decide', $inquiry), [
                'decision' => 'approve',
            ])
            ->assertForbidden();

        $this->assertSame(AgentActionProposal::STATUS_PENDING_APPROVAL, $poProposal->fresh()->status);
        $this->assertSame('pending_decision', $inquiry->fresh()->status);

        // Owner succeeds on Tier 3 PO approval & Final Partnership Decision, updating status & creating audit logs
        $this->actingAs($this->owner)
            ->post(route('approvals.approve', $poProposal))
            ->assertRedirect();

        $this->assertSame(AgentActionProposal::STATUS_EXECUTED, $poProposal->fresh()->status);
        $this->assertDatabaseHas('agent_audit_logs', [
            'tool_name' => 'proposal_decision_approve',
            'actor_type' => 'user',
            'actor_id' => $this->owner->id,
            'tier' => 3,
            'status' => 'success',
        ]);

        $this->actingAs($this->owner)
            ->post(route('partnerships.decide', $inquiry), [
                'decision' => 'approve',
            ])
            ->assertRedirect();

        $this->assertSame('approved', $inquiry->fresh()->status);
        $this->assertDatabaseHas('agent_audit_logs', [
            'tool_name' => 'partnership_final_decision',
            'actor_type' => 'user',
            'actor_id' => $this->owner->id,
            'tier' => 3,
            'status' => 'success',
        ]);
    }

    public function test_2_boundary_value_analysis_for_reservations_po_promo_and_rejections(): void
    {
        $bookingService = app(ReservationBookingService::class);
        $baseDate = now()->addDays(3)->toDateString();

        // 2a. party_size = 6 -> auto-confirmed with booking code (Tier 1)
        $res6 = $bookingService->createBooking([
            'customer_name' => 'Budi 6 Orang',
            'contact' => '081200000006',
            'party_size' => 6,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$baseDate} 09:00:00"),
            'end_time' => Carbon::parse("{$baseDate} 11:00:00"),
            'table_id' => $this->tableSmall->id,
        ]);
        $this->assertTrue($res6['success']);
        $this->assertSame('confirmed', $res6['reservation']->status);
        $this->assertNotEmpty($res6['reservation']->booking_code);
        $this->assertStringStartsWith('RSV-', $res6['reservation']->booking_code);
        $this->assertSame(1, $res6['routing']['tier']);

        // 2b. party_size = 7 -> pending_approval (Tier 2)
        $res7 = $bookingService->createBooking([
            'customer_name' => 'Sari 7 Orang',
            'contact' => '081200000007',
            'party_size' => 7,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$baseDate} 09:00:00"),
            'end_time' => Carbon::parse("{$baseDate} 11:00:00"),
            'table_id' => $this->tableMedium->id,
        ]);
        $this->assertTrue($res7['success']);
        $this->assertSame('pending_approval', $res7['reservation']->status);
        $this->assertSame(2, $res7['routing']['tier']);

        // 2c. party_size = 15 -> pending_approval (Tier 2)
        $res15 = $bookingService->createBooking([
            'customer_name' => 'Tim 15 Orang',
            'contact' => '081200000015',
            'party_size' => 15,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$baseDate} 12:00:00"),
            'end_time' => Carbon::parse("{$baseDate} 14:00:00"),
            'table_id' => $this->tableMedium->id,
        ]);
        $this->assertTrue($res15['success']);
        $this->assertSame('pending_approval', $res15['reservation']->status);
        $this->assertSame(2, $res15['routing']['tier']);

        // 2d. party_size = 16 -> escalated to Store Manager
        $res16 = $bookingService->createBooking([
            'customer_name' => 'Rombongan 16 Orang',
            'contact' => '081200000016',
            'party_size' => 16,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$baseDate} 15:00:00"),
            'end_time' => Carbon::parse("{$baseDate} 17:00:00"),
            'table_id' => $this->tableVip->id,
        ]);
        $this->assertTrue($res16['success']);
        $this->assertSame('escalated', $res16['reservation']->status);

        // 2e. is_vip = true (even with small party_size) -> escalated to Store Manager
        $resVip = $bookingService->createBooking([
            'customer_name' => 'Tamu VIP',
            'contact' => '081200000099',
            'party_size' => 2,
            'is_vip' => true,
            'start_time' => Carbon::parse("{$baseDate} 18:00:00"),
            'end_time' => Carbon::parse("{$baseDate} 20:00:00"),
            'table_id' => $this->tableVip->id,
        ]);
        $this->assertTrue($resVip['success']);
        $this->assertSame('escalated', $resVip['reservation']->status);

        // 2f. Edit/Approve PO exceeding plafon_po_idr (15,000,000) -> rejected by validation
        $poProposal = AgentActionProposal::create([
            'proposal_code' => 'PRP-T5-BOUND-PO',
            'proposal_type' => 'po',
            'tier' => 3,
            'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
            'title' => 'PO Plafon Test',
            'summary' => 'Uji batas plafon PO.',
            'payload' => [
                'supplier_id' => $this->supplier->id,
                'supplier_name' => $this->supplier->name,
                'items' => [
                    [
                        'ingredient_sku' => $this->ingredient->sku,
                        'ingredient_name' => $this->ingredient->name,
                        'quantity' => 1000,
                        'unit' => 'gram',
                        'unit_cost_idr' => 250,
                        'subtotal_idr' => 250000,
                    ],
                ],
                'total_idr' => 250000,
            ],
            'confidence_level' => 'high_confidence',
            'is_escalated_by_gate' => false,
            'ai_proposal_ref' => 'ai-t5-bound-po',
            'latency_ms' => 100,
        ]);

        // 100,000 * 250 = 25,000,000 > 15,000,000
        $this->actingAs($this->owner)
            ->patch(route('approvals.edit-approve', $poProposal), [
                'quantities' => [0 => 100000],
            ])
            ->assertSessionHasErrors('plafon_po_idr');

        // 2g. Promo with margin below min_promo_margin_pct (35.0%) -> rejected by validation
        $promoProposal = AgentActionProposal::create([
            'proposal_code' => 'PRP-T5-BOUND-PRM',
            'proposal_type' => 'promo',
            'tier' => 2,
            'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
            'title' => 'Promo Margin Test',
            'summary' => 'Uji batas margin promo.',
            'payload' => [
                'promo_name' => 'Paket Hemat',
                'bundle_price_idr' => 30000,
                'estimated_margin_pct' => 45.0,
            ],
            'confidence_level' => 'high_confidence',
            'is_escalated_by_gate' => false,
            'ai_proposal_ref' => 'ai-t5-bound-prm',
            'latency_ms' => 90,
        ]);

        $this->actingAs($this->manager)
            ->patch(route('approvals.edit-approve', $promoProposal), [
                'bundle_price_idr' => 20000,
                'estimated_margin_pct' => 29.5,
            ])
            ->assertSessionHasErrors('min_promo_margin_pct');

        // 2h. Reject without rejection_reason -> validation error; with reason -> saved to agent_memories
        $this->actingAs($this->owner)
            ->post(route('approvals.reject', $poProposal), [
                'rejection_reason' => '',
            ])
            ->assertSessionHasErrors('rejection_reason');

        $reason = 'Stok gudang masih mencukupi hingga minggu depan.';
        $this->actingAs($this->owner)
            ->post(route('approvals.reject', $poProposal), [
                'rejection_reason' => $reason,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('agent_memories', [
            'category' => 'rejection_reason',
            'reference_type' => 'agent_action_proposal',
            'reference_id' => $poProposal->id,
            'content' => $reason,
            'created_by' => $this->owner->id,
        ]);
    }

    public function test_3_anti_double_booking_rejects_overlapping_reservation_cleanly(): void
    {
        $bookingService = app(ReservationBookingService::class);
        $date = now()->addDays(4)->toDateString();

        $first = $bookingService->createBooking([
            'customer_name' => 'Pelanggan Pertama',
            'contact' => '081211111111',
            'party_size' => 4,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$date} 14:00:00"),
            'end_time' => Carbon::parse("{$date} 16:00:00"),
            'table_id' => $this->tableSmall->id,
        ]);

        $this->assertTrue($first['success']);
        $this->assertSame('confirmed', $first['reservation']->status);

        // Second reservation overlaps (15:00 - 17:00) on the exact same table_id
        $second = $bookingService->createBooking([
            'customer_name' => 'Pelanggan Kedua',
            'contact' => '081222222222',
            'party_size' => 4,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$date} 15:00:00"),
            'end_time' => Carbon::parse("{$date} 17:00:00"),
            'table_id' => $this->tableSmall->id,
        ]);

        $this->assertFalse($second['success']);
        $this->assertTrue($second['conflict']);
        $this->assertNull($second['reservation']);
        $this->assertSame(
            1,
            Reservation::where('table_id', $this->tableSmall->id)
                ->whereIn('status', ['confirmed', 'pending_approval'])
                ->count()
        );
    }

    public function test_4_graceful_degradation_when_http_ai_service_times_out_or_returns_429_or_503(): void
    {
        // Seed last known ForecastRun & ForecastResult in DB
        $run = ForecastRun::create([
            'run_code' => 'FCR-DB-LAST-01',
            'horizon_days' => 14,
            'model_used' => 'N-HiTS + LightGBM Quantile Ensemble',
            'wape' => 0.1120,
            'mae' => 165000.0000,
            'confidence_status' => 'high_confidence',
            'status' => 'completed',
            'notes' => 'Data historis terakhir di DB.',
            'run_at' => now()->subHours(2),
        ]);

        ForecastResult::create([
            'forecast_run_id' => $run->id,
            'target_type' => 'revenue',
            'target_id' => null,
            'forecast_date' => now()->addDay()->toDateString(),
            'q10' => 2400000,
            'q50' => 2950000,
            'q90' => 3500000,
            'rop_suggested' => null,
            'confidence_status' => 'high_confidence',
        ]);

        $scenarios = [
            'timeout' => function (): void {
                Http::fake(function () {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                });
            },
            'http_429' => function (): void {
                Http::fake([
                    '*' => Http::response(['detail' => 'Too Many Requests'], 429),
                ]);
            },
            'http_503' => function (): void {
                Http::fake([
                    '*' => Http::response(['detail' => 'Service Unavailable'], 503),
                ]);
            },
        ];

        foreach ($scenarios as $scenarioName => $setupFake) {
            config([
                'services.ai.driver' => 'http',
                'services.ai.base_url' => 'http://ai-service:8001',
                'services.ai.token' => 'test-token',
                'services.ai.timeout' => 3,
            ]);
            Cache::forget('brise.ai_health.http');
            $this->app->forgetInstance(AiServiceInterface::class);

            $setupFake();

            // 1) Dashboard BI returns HTTP 200 with AI disconnected banner
            $this->actingAs($this->owner)
                ->get('/dashboard')
                ->assertOk()
                ->assertSee('Layanan AI sedang tidak terhubung');

            // 2) Forecasts module returns HTTP 200 displaying last DB forecast data & AI disconnected banner
            $this->actingAs($this->owner)
                ->get('/forecasts')
                ->assertOk()
                ->assertSee('FCR-DB-LAST-01')
                ->assertSee('Layanan AI sedang tidak terhubung');

            // 3) Triggering forecast run degrades gracefully (no 500 error)
            $this->actingAs($this->owner)
                ->post('/forecasts/run', ['horizon_days' => 14])
                ->assertRedirect()
                ->assertSessionHas('warning');

            // 4) Approvals queue returns HTTP 200 with AI disconnected banner
            $this->actingAs($this->owner)
                ->get('/approvals')
                ->assertOk()
                ->assertSee('Layanan AI sedang tidak terhubung');

            // 5) Proactive scan degrades gracefully (no 500 error)
            $this->actingAs($this->owner)
                ->post('/approvals/scan')
                ->assertRedirect()
                ->assertSessionHas('warning');
        }
    }

    public function test_5_audit_log_immutability_and_sla_timestamps(): void
    {
        // Verify no edit/update/delete routes exist for audit-logs
        $auditRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'audit-logs'));

        $this->assertNotEmpty($auditRoutes);
        foreach ($auditRoutes as $route) {
            $methods = $route->methods();
            $this->assertNotContains('PUT', $methods);
            $this->assertNotContains('PATCH', $methods);
            $this->assertNotContains('DELETE', $methods);
        }

        // Verify direct mutating HTTP requests fail cleanly (404/405)
        $log = AgentAuditLog::create([
            'tool_name' => 'forecast_trigger',
            'actor_type' => 'agent',
            'actor_id' => null,
            'tier' => 1,
            'input_summary' => ['horizon_days' => 14],
            'output_summary' => ['run_code' => 'FCR-AUDIT-01'],
            'status' => 'success',
            'execution_ms' => 245,
            'created_at' => now(),
        ]);

        $this->actingAs($this->owner)
            ->delete("/audit-logs/{$log->id}")
            ->assertStatus(404);

        $this->actingAs($this->owner)
            ->patch("/audit-logs/{$log->id}", ['status' => 'failed'])
            ->assertStatus(404);

        // Verify SLA & timestamp fields are recorded completely
        $freshLog = $log->fresh();
        $this->assertNotNull($freshLog->created_at);
        $this->assertIsInt($freshLog->execution_ms);
        $this->assertSame(245, $freshLog->execution_ms);

        $this->actingAs($this->owner)
            ->get('/audit-logs')
            ->assertOk()
            ->assertSee('forecast_trigger')
            ->assertSee('245');
    }
}
