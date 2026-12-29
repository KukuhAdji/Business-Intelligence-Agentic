<?php

namespace Tests\Feature;

use App\Models\AgentActionProposal;
use App\Models\AppNotification;
use App\Models\BusinessRule;
use App\Models\CafeTable;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\PartnershipInquiry;
use App\Models\RecipeBom;
use App\Models\Reservation;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Services\PartnershipTriageService;
use App\Services\ReservationBookingService;
use App\Services\SupplyChainService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake([
            '*/api/v1/health' => Http::response(['status' => 'healthy', 'database_connected' => true], 200),
            '*/api/v1/concierge/booking-chat' => Http::response(['reply_text' => 'OK', 'extracted_slots' => []], 200),
            '*/api/v1/proposals/resume' => Http::response(['resumed_status' => 'executed'], 200),
        ]);

        $this->owner = User::factory()->create(['role' => User::ROLE_OWNER]);
        $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
    }

    public function test_manager_dashboard_occupancy_uses_table_id_and_excludes_maintenance(): void
    {
        $t1 = CafeTable::create(['code' => 'IN-01', 'name' => 'Indoor 1', 'capacity' => 4, 'area' => 'indoor', 'status' => 'available']);
        CafeTable::create(['code' => 'IN-02', 'name' => 'Indoor 2', 'capacity' => 4, 'area' => 'indoor', 'status' => 'available']);
        CafeTable::create(['code' => 'MT-01', 'name' => 'Maint', 'capacity' => 4, 'area' => 'indoor', 'status' => 'maintenance']);

        Reservation::create([
            'booking_code' => 'RSV-OCC001',
            'customer_name' => 'Tamu Uji',
            'contact' => '081200001111',
            'table_id' => $t1->id,
            'start_time' => now()->setTime(11, 0),
            'end_time' => now()->setTime(13, 0),
            'party_size' => 2,
            'status' => Reservation::STATUS_CONFIRMED,
            'tier' => 1,
        ]);

        $resp = $this->actingAs($this->manager)->get(route('manager.dashboard'))->assertOk();
        $occupancy = $resp->viewData('occupancyChart');

        $this->assertSame(50, $occupancy['occupancyPct']);
        $this->assertSame([1, 1], $occupancy['values']);
    }

    public function test_supply_chain_state_machine_and_token_invalidation_on_supplier_switch(): void
    {
        $supA = Supplier::create(['code' => 'SUP-A', 'name' => 'Mitra A', 'contact_name' => 'A', 'phone' => '0811', 'whatsapp_number' => '62811', 'email' => 'a@test.id', 'lead_time_days' => 2, 'is_active' => true]);
        $supB = Supplier::create(['code' => 'SUP-B', 'name' => 'Mitra B', 'contact_name' => 'B', 'phone' => '0822', 'whatsapp_number' => '62822', 'email' => 'b@test.id', 'lead_time_days' => 1, 'is_active' => true]);

        $plainToken = 'old-supplier-token-1234567890';
        $order = SupplierOrder::create([
            'po_code' => 'PO-AUDIT-01',
            'supplier_id' => $supA->id,
            'items' => [],
            'total_idr' => 500000,
            'status' => SupplierOrder::STATUS_SENT_BY_AI,
            'confirmation_token_hash' => hash('sha256', $plainToken),
            'confirmation_expires_at' => now()->addHours(24),
        ]);

        $service = app(SupplyChainService::class);
        $service->switchSupplier($order, $supB, $this->owner, dispatchImmediately: false);

        $order->refresh();
        $this->assertSame($supB->id, $order->supplier_id);
        $this->assertNull($order->confirmation_token_hash);
        $this->assertNull($order->confirmation_expires_at);

        // Old supplier token must now be invalid.
        $confirmRes = $service->confirmByEmailToken($plainToken);
        $this->assertSame('invalid', $confirmRes['state']);

        // Draft PO cannot be received physically.
        $this->expectException(ValidationException::class);
        $service->receiveOrder($order, $this->manager);
    }

    public function test_delivered_po_cannot_be_switched_or_rejected(): void
    {
        $supA = Supplier::create(['code' => 'SUP-D1', 'name' => 'Mitra D1', 'contact_name' => 'A', 'phone' => '0811', 'whatsapp_number' => '62811', 'email' => 'd1@test.id', 'lead_time_days' => 2, 'is_active' => true]);
        $supB = Supplier::create(['code' => 'SUP-D2', 'name' => 'Mitra D2', 'contact_name' => 'B', 'phone' => '0822', 'whatsapp_number' => '62822', 'email' => 'd2@test.id', 'lead_time_days' => 1, 'is_active' => true]);

        $token = 'delivered-po-token-xyz';
        $order = SupplierOrder::create([
            'po_code' => 'PO-DELIV-01',
            'supplier_id' => $supA->id,
            'items' => [],
            'total_idr' => 250000,
            'status' => SupplierOrder::STATUS_DELIVERED,
            'confirmation_token_hash' => hash('sha256', $token),
            'confirmation_expires_at' => now()->addHours(10),
        ]);

        $service = app(SupplyChainService::class);

        try {
            $service->switchSupplier($order, $supB, $this->owner, false);
            $this->fail('Expected ValidationException when switching delivered PO.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $this->expectException(ValidationException::class);
        $service->handleSupplierConfirmation($token, 'reject', 'Sudah habis');
    }

    public function test_preferred_area_precedes_capacity_and_booking_chat_handles_invalid_dates_and_hours(): void
    {
        $indoorSmall = CafeTable::create(['code' => 'IN-SM', 'name' => 'Indoor 2', 'capacity' => 2, 'area' => 'indoor', 'status' => 'available']);
        $outdoorMed = CafeTable::create(['code' => 'OUT-MD', 'name' => 'Outdoor 6', 'capacity' => 6, 'area' => 'outdoor', 'status' => 'available']);

        $bookingService = app(ReservationBookingService::class);
        $start = now()->addDays(2)->setTime(15, 0);
        $end = $start->copy()->addHours(2);

        $tables = $bookingService->findAvailableTables($start, $end, 2, 'outdoor');
        $this->assertSame($outdoorMed->id, $tables->first()->id);
        $this->assertSame($indoorSmall->id, $tables->last()->id);

        // Operating hours check (23:00 should be rejected gracefully without 500)
        $tomorrow = now()->addDay()->toDateString();
        $this->postJson(route('customer.booking.chat'), [
            'message' => 'Booking 2 orang jam 23:00',
            'action' => 'check_availability',
            'date' => $tomorrow,
            'time' => '23:00',
            'party_size' => 2,
            'duration_hours' => 2,
        ])->assertOk()->assertJsonPath('booking', null);
    }

    public function test_invalid_date_filters_on_spaces_and_audit_log_do_not_500(): void
    {
        $this->actingAs($this->manager)
            ->get(route('manager.spaces.index', ['date' => 'not-a-date']))
            ->assertOk();

        $this->actingAs($this->owner)
            ->get(route('owner.audit-log.index', ['date_from' => '2026-99-99', 'date_to' => 'invalid', 'status' => 'partial']))
            ->assertOk();
    }

    public function test_owner_proposal_decision_enforces_guardrail_and_rule_caps_margin_pct(): void
    {
        $marginRule = BusinessRule::create([
            'key' => 'min_promo_margin_pct',
            'label' => 'Minimum Margin Promo',
            'value' => ['percentage' => 35],
            'value_type' => 'decimal',
        ]);

        // Margin > 95% must be rejected
        $this->actingAs($this->owner)
            ->put(route('owner.decisions.rules.update', $marginRule), ['rule_value' => 150])
            ->assertSessionHasErrors('rule_value');

        // Proposal below guardrail margin (20% < 35%) must be blocked with 422
        $lowMarginProposal = AgentActionProposal::create([
            'proposal_code' => 'PRP-LOWMGN',
            'proposal_type' => 'promo_bundling',
            'tier' => 2,
            'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
            'title' => 'Promo Rugi',
            'summary' => 'Margin 20%',
            'payload' => ['promo_price_idr' => 20000, 'estimated_margin_pct' => 20.0],
        ]);

        $this->actingAs($this->owner)
            ->postJson(route('owner.command-center.proposals.decide', $lowMarginProposal), ['decision' => 'approve'])
            ->assertStatus(422);

        $this->assertSame(AgentActionProposal::STATUS_PENDING_APPROVAL, $lowMarginProposal->fresh()->status);
    }

    public function test_partnership_cannot_be_decided_twice(): void
    {
        $inq = PartnershipInquiry::create([
            'inquiry_code' => 'PRT-ONCE-01',
            'organization_name' => 'PT Uji',
            'contact_name' => 'Budi',
            'contact_email' => 'budi@uji.id',
            'contact_phone' => '08123',
            'event_title' => 'Sponsor',
            'event_type' => PartnershipInquiry::TYPE_SPONSORSHIP,
            'description' => 'Proposal uji double approval.',
            'status' => PartnershipInquiry::STATUS_PENDING_DECISION,
        ]);

        $triage = app(PartnershipTriageService::class);
        $triage->decideFinal($inq, $this->owner, 'approve');

        $this->expectException(ValidationException::class);
        $triage->decideFinal($inq->fresh(), $this->owner, 'approve');
    }

    public function test_inventory_cost_update_recalculates_menu_cogs_and_opname_zero_works(): void
    {
        $ing = Ingredient::create([
            'sku' => 'ING-TST-1',
            'name' => 'Susu Test',
            'unit' => 'ml',
            'current_stock' => 100,
            'reorder_point' => 50,
            'unit_cost_idr' => 20,
            'category' => 'perishable',
            'is_active' => true,
        ]);

        $menu = MenuItem::create([
            'sku' => 'MNU-TST-1',
            'slug' => 'latte-test',
            'name' => 'Latte Test',
            'category' => 'coffee',
            'display_category' => 'Coffee',
            'category_slug' => 'coffee',
            'price_idr' => 25000,
            'cogs_idr' => 2000,
            'margin_pct' => 92,
            'is_available' => true,
        ]);

        RecipeBom::create([
            'menu_item_id' => $menu->id,
            'ingredient_id' => $ing->id,
            'quantity_required' => 100,
            'unit' => 'ml',
        ]);

        $this->actingAs($this->manager)
            ->put(route('manager.inventory.ingredients.update', $ing), [
                'sku' => 'ING-TST-1',
                'name' => 'Susu Test',
                'unit' => 'ml',
                'reorder_point' => 50,
                'unit_cost_idr' => 50,
                'category' => 'perishable',
                'is_active' => 1,
            ])->assertRedirect();

        $this->assertSame(5000, (int) $menu->fresh()->cogs_idr);
        $this->assertEquals(80.0, (float) $menu->fresh()->margin_pct);

        // Opname adjustment to 0 is allowed
        $this->actingAs($this->manager)
            ->post(route('manager.inventory.movements.store', $ing), [
                'movement_type' => 'opname_adjustment',
                'quantity' => 0,
                'notes' => 'Stok kosong hasil opname',
            ])->assertRedirect();

        $this->assertEquals(0.0, (float) $ing->fresh()->current_stock);
        $lastMove = StockMovement::latest('id')->firstOrFail();
        $this->assertEquals(-100.0, (float) $lastMove->quantity_delta);
        $this->assertEquals(0.0, (float) $lastMove->stock_after);
    }

    public function test_notification_mark_read_blocks_open_redirect(): void
    {
        $notif = AppNotification::create([
            'recipient_id' => $this->owner->id,
            'role_target' => User::ROLE_OWNER,
            'type' => 'system',
            'title' => 'Uji Redirect',
            'body' => 'Body',
            'action_url' => 'https://evil.example.com/phish',
        ]);

        $resp = $this->actingAs($this->owner)
            ->from('/owner/dashboard')
            ->post(route('notifications.read', $notif));

        $resp->assertRedirect('/owner/dashboard');
    }
}
