<?php

namespace Tests\Feature;

use App\Contracts\AiServiceInterface;
use App\Models\AgentAuditLog;
use App\Models\BusinessRule;
use App\Models\CafeTable;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\PartnershipInquiry;
use App\Models\RecipeBom;
use App\Models\Reservation;
use App\Models\StockAlert;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Services\ReservationBookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BriseProductionFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $customer;

    private Supplier $primarySupplier;

    private Supplier $fallbackSupplier;

    private Ingredient $coffeeBeans;

    private Ingredient $milk;

    private MenuItem $signatureLatte;

    private CafeTable $tableSmall;

    private CafeTable $tableMedium;

    private CafeTable $tableVip;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            '*/api/v1/health' => Http::response([
                'status' => 'healthy',
                'database_connected' => true,
                'message' => 'Layanan AI aktif.',
            ], 200),
            '*/api/v1/concierge/menu-recommend' => Http::response([
                'session_id' => 'test-menu',
                'reply_text' => 'Rekomendasi kopi creamy untuk Anda.',
                'extracted_preferences' => ['flavor' => 'creamy'],
                'recommendations' => [],
                'tool_steps' => ['Membaca menu aktif dari PostgreSQL'],
            ], 200),
            '*/api/v1/concierge/partnership' => Http::response([
                'inquiry_id' => 1,
                'fit_score' => 86.5,
                'extracted_params' => ['recommended_area' => 'VIP Room'],
                'draft_reply' => 'Terima kasih atas proposal kerja sama Anda.',
                'recommended_tier' => 3,
            ], 200),
            '*/api/v1/supply-chain/dispatch-po/*' => Http::response([
                'dispatched' => true,
                'message' => 'PO berhasil dikirim ke mitra stok.',
            ], 200),
            '*/api/v1/owner/command' => Http::response([
                'intent' => 'executive_snapshot',
                'status' => 'completed',
                'tool_steps' => ['Membaca agregat omzet 30 hari'],
                'reply_text' => 'Ringkasan operasional berhasil dibaca dari PostgreSQL.',
                'execution_result' => ['active_alerts' => 1],
            ], 200),
            '*/api/v1/proposals/resume' => Http::response([
                'resumed_status' => 'executed',
                'memory_recorded' => true,
            ], 200),
        ]);

        $this->owner = User::factory()->create([
            'name' => 'Pemilik BRISE',
            'email' => 'owner@brise-jember.id',
            'role' => User::ROLE_OWNER,
        ]);

        $this->manager = User::factory()->create([
            'name' => 'Manajer Operasional',
            'email' => 'manager@brise-jember.id',
            'role' => User::ROLE_MANAGER,
        ]);

        $this->customer = User::factory()->create([
            'name' => 'Dina Pelanggan',
            'email' => 'dina@example.com',
            'role' => User::ROLE_USER,
        ]);

        BusinessRule::create([
            'key' => 'plafon_po_idr',
            'label' => 'Plafon PO Maksimal',
            'value' => ['amount' => 15000000],
            'value_type' => 'integer',
        ]);

        BusinessRule::create([
            'key' => 'auto_restock_po_plafon_idr',
            'label' => 'Plafon PO Otomatis Agen',
            'value' => ['amount' => 2500000],
            'value_type' => 'integer',
        ]);

        BusinessRule::create([
            'key' => 'max_auto_party_size',
            'label' => 'Batas Otomatis Reservasi',
            'value' => ['guests' => 6],
            'value_type' => 'integer',
        ]);

        $this->primarySupplier = Supplier::create([
            'code' => 'SUP-IJEN',
            'name' => 'Kopi Nusantara Ijen',
            'contact_name' => 'Budi',
            'phone' => '081234567890',
            'whatsapp_number' => '6281234567890',
            'email' => 'order@ijen.id',
            'lead_time_days' => 2,
            'is_active' => true,
        ]);

        $this->fallbackSupplier = Supplier::create([
            'code' => 'SUP-JBR2',
            'name' => 'Roastery Cadangan Jember',
            'contact_name' => 'Siti',
            'phone' => '081299998888',
            'whatsapp_number' => '6281299998888',
            'email' => 'cadangan@jember.id',
            'lead_time_days' => 1,
            'is_active' => true,
        ]);

        $this->coffeeBeans = Ingredient::create([
            'sku' => 'ING-BN-01',
            'name' => 'Biji Kopi Arabika Ijen',
            'unit' => 'gram',
            'current_stock' => 2000,
            'reorder_point' => 3000,
            'unit_cost_idr' => 250,
            'category' => 'beans',
            'preferred_supplier_id' => $this->primarySupplier->id,
            'fallback_supplier_id' => $this->fallbackSupplier->id,
            'is_active' => true,
        ]);

        $this->milk = Ingredient::create([
            'sku' => 'ING-MLK-01',
            'name' => 'Susu Segar Pasteurisasi',
            'unit' => 'ml',
            'current_stock' => 5000,
            'reorder_point' => 8000,
            'unit_cost_idr' => 24,
            'shelf_life_days' => 7,
            'category' => 'perishable',
            'preferred_supplier_id' => $this->primarySupplier->id,
            'fallback_supplier_id' => $this->fallbackSupplier->id,
            'is_active' => true,
        ]);

        $this->signatureLatte = MenuItem::create([
            'sku' => 'MNU-BRS-01',
            'slug' => 'brise-signature-latte',
            'name' => 'BRISE Signature Latte',
            'category' => 'coffee',
            'display_category' => 'Signature',
            'category_slug' => 'signature',
            'price_idr' => 28000,
            'cost_idr' => 11000,
            'is_available' => true,
            'is_featured' => true,
            'taste_tags' => ['creamy', 'manis'],
            'dietary_tags' => ['halal'],
            'description' => 'Espresso house blend dengan susu segar dan sirup gula aren.',
        ]);

        RecipeBom::create([
            'menu_item_id' => $this->signatureLatte->id,
            'ingredient_id' => $this->coffeeBeans->id,
            'quantity_required' => 18,
            'unit' => 'gram',
        ]);

        RecipeBom::create([
            'menu_item_id' => $this->signatureLatte->id,
            'ingredient_id' => $this->milk->id,
            'quantity_required' => 150,
            'unit' => 'ml',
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
            'capacity' => 25,
            'area' => 'meeting_corner',
            'status' => 'available',
        ]);
    }

    public function test_1_three_role_rbac_isolation_and_owner_hard_gate(): void
    {
        // Guest redirected to login on authenticated routes
        foreach (['/aktivitas-saya', '/manager/dashboard', '/owner/dashboard'] as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }

        // User Umum can register and access /aktivitas-saya, but gets 403 on Manager & Owner routes
        $this->actingAs($this->customer)->get('/aktivitas-saya')->assertOk();
        $this->actingAs($this->customer)->get('/manager/dashboard')->assertForbidden();
        $this->actingAs($this->customer)->get('/manager/penjualan')->assertForbidden();
        $this->actingAs($this->customer)->get('/owner/dashboard')->assertForbidden();
        $this->actingAs($this->customer)->get('/owner/command-center')->assertForbidden();

        // Manager accesses all 6 Manager pages, but receives strict 403 on all Owner routes
        foreach ([
            '/manager/dashboard',
            '/manager/penjualan',
            '/manager/prediksi-nhits',
            '/manager/inventori',
            '/manager/mitra-stok',
            '/manager/operasional-ruang',
        ] as $managerRoute) {
            $this->actingAs($this->manager)->get($managerRoute)->assertOk();
        }

        foreach ([
            '/owner/dashboard',
            '/owner/command-center',
            '/owner/notifikasi-stok',
            '/owner/keputusan-bisnis',
            '/owner/audit-log',
        ] as $ownerRoute) {
            $this->actingAs($this->manager)->get($ownerRoute)->assertForbidden();
        }

        // Owner accesses all Owner & Manager routes
        foreach ([
            '/owner/dashboard',
            '/owner/command-center',
            '/owner/notifikasi-stok',
            '/owner/keputusan-bisnis',
            '/owner/audit-log',
            '/manager/dashboard',
        ] as $route) {
            $this->actingAs($this->owner)->get($route)->assertOk();
        }
    }

    public function test_2_customer_registration_booking_boundaries_anti_double_booking_and_partnership_pdf(): void
    {
        Storage::fake('public');

        // Real customer registration creates 'user' role and redirects to /aktivitas-saya
        $this->post('/register', [
            'name' => 'Rani Pengunjung',
            'email' => 'rani@example.com',
            'phone' => '081355556666',
            'password' => 'RahasiaBrise123!',
            'password_confirmation' => 'RahasiaBrise123!',
        ])->assertRedirect(route('customer.activity'));

        $this->assertDatabaseHas('users', [
            'email' => 'rani@example.com',
            'role' => User::ROLE_USER,
        ]);

        // Public portal pages render cleanly and Menu AI endpoint returns DB-curated recommendations
        $this->get('/menu-ai')->assertOk()->assertSee('AI Barista BRISE Jember');
        $this->postJson(route('customer.menu-ai.recommend'), [
            'prompt' => 'Saya mau kopi creamy di bawah 35rb',
        ])->assertOk()->assertJsonPath('recommendations.0.sku', 'MNU-BRS-01');
        $this->get('/booking')->assertOk();
        $this->get('/kerjasama')->assertOk();

        // Booking boundaries & anti double-booking
        $bookingService = app(ReservationBookingService::class);
        $date = now()->addDays(3)->toDateString();

        $res6 = $bookingService->createBooking([
            'user_id' => $this->customer->id,
            'customer_name' => 'Kelompok 6',
            'contact' => '081200000006',
            'party_size' => 6,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$date} 10:00:00"),
            'end_time' => Carbon::parse("{$date} 12:00:00"),
            'table_id' => $this->tableSmall->id,
            'preselected_menus' => [['menu_id' => $this->signatureLatte->id, 'name' => 'BRISE Signature Latte', 'qty' => 2]],
        ]);
        $this->assertTrue($res6['success']);
        $this->assertSame('confirmed', $res6['reservation']->status);
        $this->assertSame(1, $res6['routing']['tier']);

        // Overlapping booking on the exact same table is blocked
        $conflict = $bookingService->createBooking([
            'customer_name' => 'Kelompok Tabrakan',
            'contact' => '081200000099',
            'party_size' => 4,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$date} 11:00:00"),
            'end_time' => Carbon::parse("{$date} 13:00:00"),
            'table_id' => $this->tableSmall->id,
        ]);
        $this->assertFalse($conflict['success']);
        $this->assertTrue($conflict['conflict']);

        // party_size=7 -> Tier 2 pending_approval; party_size=16 -> escalated
        $res7 = $bookingService->createBooking([
            'customer_name' => 'Kelompok 7',
            'contact' => '081200000007',
            'party_size' => 7,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$date} 10:00:00"),
            'end_time' => Carbon::parse("{$date} 12:00:00"),
            'table_id' => $this->tableMedium->id,
        ]);
        $this->assertSame('pending_approval', $res7['reservation']->status);

        $res16 = $bookingService->createBooking([
            'customer_name' => 'Komunitas 16',
            'contact' => '081200000016',
            'party_size' => 16,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$date} 14:00:00"),
            'end_time' => Carbon::parse("{$date} 16:00:00"),
            'table_id' => $this->tableVip->id,
        ]);
        $this->assertSame('escalated', $res16['reservation']->status);

        // Partnership submission with PDF upload stores file and notifies Owner
        $pdf = UploadedFile::fake()->create('proposal-acara.pdf', 120, 'application/pdf');
        $this->actingAs($this->customer)
            ->post(route('customer.partnership.store'), [
                'organization_name' => 'Komunitas Desain Jember',
                'contact_name' => 'Dina Pelanggan',
                'contact_email' => 'dina@example.com',
                'contact_phone' => '081355551111',
                'event_title' => 'Diskusi Tipografi Kopi',
                'event_type' => 'workshop',
                'requested_date' => now()->addDays(10)->toDateString(),
                'guests_estimate' => 25,
                'budget_idr' => 3000000,
                'space_needs' => 'VIP Room',
                'description' => 'Acara workshop desain untuk 25 peserta dengan paket kopi.',
                'proposal_file' => $pdf,
            ])
            ->assertRedirect(route('customer.partnership'));

        $inquiry = PartnershipInquiry::first();
        $this->assertNotNull($inquiry);
        $this->assertNotNull($inquiry->proposal_pdf_path);
        Storage::disk('public')->assertExists($inquiry->proposal_pdf_path);
        $this->assertDatabaseHas('notifications', [
            'role_target' => User::ROLE_OWNER,
            'type' => 'partnership_new',
        ]);
    }

    public function test_3_manager_sales_recording_bom_deduction_and_csv_batch_import(): void
    {
        // Multi-item manual sale: 3 cups of BRISE Signature Latte -> deducts 54g beans & 450ml milk
        $this->actingAs($this->manager)
            ->post(route('manager.sales.store'), [
                'payment_method' => 'qris',
                'items' => [
                    [
                        'menu_item_id' => $this->signatureLatte->id,
                        'quantity' => 3,
                        'discount_idr' => 0,
                    ],
                ],
            ])
            ->assertRedirect(route('manager.sales.index'));

        $this->assertEquals(1946.0, (float) $this->coffeeBeans->fresh()->current_stock);
        $this->assertEquals(4550.0, (float) $this->milk->fresh()->current_stock);
        $this->assertDatabaseHas('stock_movements', [
            'ingredient_id' => $this->coffeeBeans->id,
            'movement_type' => 'sale_deduction',
        ]);

        // CSV batch preview & import (2 more cups)
        $csvContent = "sold_at,menu_sku,quantity,payment_method,discount_idr\n"
            .now()->toDateTimeString().",MNU-BRS-01,2,cash,0\n"
            .now()->toDateTimeString().",SKU-TIDAK-ADA,1,cash,0\n";
        $csvFile = UploadedFile::fake()->createWithContent('rekap-kasir.csv', $csvContent);

        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-preview'), ['csv_file' => $csvFile])
            ->assertRedirect(route('manager.sales.index', ['tab' => 'csv']))
            ->assertSessionHas('sales_csv_preview');

        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-import'))
            ->assertRedirect(route('manager.sales.index'));

        // Additional 2 cups deducts 36g beans (1946 - 36 = 1910) & 300ml milk (4550 - 300 = 4250)
        $this->assertEquals(1910.0, (float) $this->coffeeBeans->fresh()->current_stock);
        $this->assertEquals(4250.0, (float) $this->milk->fresh()->current_stock);
    }

    public function test_4_supply_chain_dispatch_signed_supplier_confirmation_and_manager_goods_receiving(): void
    {
        $run = ForecastRun::create([
            'run_code' => 'NHITS-TEST-01',
            'horizon_days' => 30,
            'model_used' => 'PyTorch N-HiTS Multi-Quantile [14,7,1]',
            'wape' => 0.061,
            'mae' => 52000,
            'mape' => 0.059,
            'confidence_status' => 'high_confidence',
            'status' => 'completed',
            'run_at' => now(),
        ]);

        $alert = StockAlert::create([
            'alert_code' => 'ALT-TEST-01',
            'forecast_run_id' => $run->id,
            'ingredient_id' => $this->coffeeBeans->id,
            'projected_demand_30d' => 12000,
            'projected_demand_q90' => 15000,
            'current_stock_snapshot' => 2000,
            'rop_suggested' => 3200,
            'projected_stockout_date' => now()->addDays(5)->toDateString(),
            'recommended_order_qty' => 10000,
            'severity' => 'critical',
            'status' => StockAlert::STATUS_NOTIFIED_OWNER,
            'notified_owner_at' => now(),
        ]);

        $plainToken = 'test-token-konfirmasi-po-brise-2026-aman';
        $order = SupplierOrder::create([
            'po_code' => 'PO-20261226-001',
            'supplier_id' => $this->primarySupplier->id,
            'stock_alert_id' => $alert->id,
            'items' => [
                [
                    'ingredient_sku' => $this->coffeeBeans->sku,
                    'ingredient_name' => $this->coffeeBeans->name,
                    'quantity' => 5000,
                    'unit' => 'gram',
                    'unit_cost_idr' => 250,
                    'subtotal_idr' => 1250000,
                ],
            ],
            'total_idr' => 1250000,
            'expected_delivery_date' => now()->addDays(2)->toDateString(),
            'status' => SupplierOrder::STATUS_DRAFT,
            'confirmation_token_hash' => hash('sha256', $plainToken),
            'confirmation_expires_at' => now()->addHours(72),
        ]);

        // Manager cannot dispatch or switch supplier (403)
        $this->actingAs($this->manager)
            ->post(route('owner.stock-alerts.dispatch', $order))
            ->assertForbidden();

        // Owner dispatches PO & views official printable PO document
        $this->actingAs($this->owner)
            ->post(route('owner.stock-alerts.dispatch', $order), ['note' => 'Prioritas pengiriman pagi'])
            ->assertRedirect();

        $this->actingAs($this->owner)
            ->get(route('owner.po.print', $order))
            ->assertOk()
            ->assertSee('PO-20261226-001');

        // External Supplier opens signed link without login and confirms 1-click
        $this->get(route('supplier.confirm.show', $plainToken))
            ->assertOk()
            ->assertSee('PO-20261226-001');

        $this->post(route('supplier.confirm.respond', $plainToken), [
            'decision' => 'confirm',
            'note' => 'Siap kirim besok pukul 09.00 WIB.',
        ])->assertRedirect(route('supplier.confirm.show', $plainToken));

        $this->assertSame(SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER, $order->fresh()->status);

        // Manager receives goods -> ingredient current_stock increases (+5000g -> 7000g) & alert resolved
        $this->actingAs($this->manager)
            ->post(route('manager.inventory.po.receive', $order))
            ->assertRedirect();

        $this->assertSame(SupplierOrder::STATUS_DELIVERED, $order->fresh()->status);
        $this->assertSame(StockAlert::STATUS_RESOLVED, $alert->fresh()->status);
        $this->assertEquals(7000.0, (float) $this->coffeeBeans->fresh()->current_stock);
    }

    public function test_5_graceful_degradation_when_fastapi_times_out_or_returns_429_or_503(): void
    {
        $run = ForecastRun::create([
            'run_code' => 'NHITS-LAST-KNOWN',
            'horizon_days' => 30,
            'model_used' => 'PyTorch N-HiTS Multi-Quantile [14,7,1]',
            'wape' => 0.065,
            'mae' => 54000,
            'mape' => 0.061,
            'confidence_status' => 'high_confidence',
            'status' => 'completed',
            'run_at' => now()->subHour(),
        ]);

        ForecastResult::create([
            'forecast_run_id' => $run->id,
            'target_type' => 'revenue',
            'target_id' => null,
            'forecast_date' => now()->addDay()->toDateString(),
            'q10' => 820000,
            'q50' => 950000,
            'q90' => 1120000,
            'confidence_status' => 'high_confidence',
        ]);

        $scenarios = [
            'timeout' => fn () => Http::fake(function () {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }),
            'http_429' => fn () => Http::fake(['*' => Http::response(['detail' => 'Rate limited'], 429)]),
            'http_503' => fn () => Http::fake(['*' => Http::response(['detail' => 'Service Unavailable'], 503)]),
        ];

        foreach ($scenarios as $setupFake) {
            Cache::forget('brise.ai_health');
            $this->app->forgetInstance(AiServiceInterface::class);
            $setupFake();

            // Manager forecast view stays HTTP 200 and displays last DB run
            $this->actingAs($this->manager)
                ->get(route('manager.forecasts.index'))
                ->assertOk()
                ->assertSee('NHITS-LAST-KNOWN');

            // Triggering N-HiTS degrades cleanly (warning flash, no 500)
            $this->actingAs($this->manager)
                ->post(route('manager.forecasts.run'), ['horizon_days' => 30])
                ->assertRedirect()
                ->assertSessionHas('warning');

            // Owner Command Center stays HTTP 200 and degrades cleanly on command
            $this->actingAs($this->owner)
                ->get(route('owner.command-center.index'))
                ->assertOk();

            $this->actingAs($this->owner)
                ->postJson(route('owner.command-center.execute'), [
                    'command' => 'Ringkas status operasional bulan ini',
                ])
                ->assertOk()
                ->assertJsonPath('status', 'failed');
        }
    }

    public function test_6_owner_partnership_decision_guardrail_update_and_immutable_audit_log(): void
    {
        $inquiry = PartnershipInquiry::create([
            'inquiry_code' => 'KMT-OWNER-01',
            'organization_name' => 'Komunitas Film Jember',
            'contact_name' => 'Bagas',
            'contact_email' => 'bagas@film.id',
            'contact_phone' => '081277776666',
            'event_title' => 'Pemutaran Film Pendek',
            'event_type' => 'community_screening',
            'requested_date' => now()->addDays(6)->toDateString(),
            'guests_estimate' => 22,
            'budget_idr' => 3200000,
            'description' => 'Screening film lokal dan bincang sutradara.',
            'fit_score' => 89.0,
            'status' => 'pending_decision',
        ]);

        // Manager cannot decide partnership or edit guardrails
        $this->actingAs($this->manager)
            ->post(route('owner.decisions.partnership', $inquiry), ['decision' => 'approve'])
            ->assertForbidden();

        // Owner approves partnership and locks VIP room
        $this->actingAs($this->owner)
            ->post(route('owner.decisions.partnership', $inquiry), [
                'decision' => 'approve',
                'lock_room' => 1,
                'table_id' => $this->tableVip->id,
                'start_hour' => '18:00',
                'end_hour' => '21:00',
            ])
            ->assertRedirect(route('owner.decisions.index'));

        $this->assertSame('approved', $inquiry->fresh()->status);
        $this->assertSame(1, Reservation::where('table_id', $this->tableVip->id)->where('status', 'confirmed')->count());

        // Owner updates guardrail business rule
        $rule = BusinessRule::where('key', 'plafon_po_idr')->firstOrFail();
        $this->actingAs($this->owner)
            ->put(route('owner.decisions.rules.update', $rule), [
                'rule_value' => 18000000,
                'description' => 'Penyesuaian plafon musim ramai kampus.',
            ])
            ->assertRedirect(route('owner.decisions.index'));

        $this->assertSame(18000000, (int) $rule->fresh()->value['amount']);

        // Audit logs have strictly read-only GET routes and reject DELETE/PATCH
        $auditRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r): bool => str_contains($r->uri(), 'audit-log'));

        $this->assertNotEmpty($auditRoutes);
        foreach ($auditRoutes as $route) {
            $this->assertNotContains('PUT', $route->methods());
            $this->assertNotContains('PATCH', $route->methods());
            $this->assertNotContains('DELETE', $route->methods());
        }

        $log = AgentAuditLog::latest('id')->first();
        $this->assertNotNull($log);
        $this->actingAs($this->owner)->delete("/owner/audit-log/{$log->id}")->assertStatus(404);
        $this->actingAs($this->owner)->get(route('owner.audit-log.index'))->assertOk()->assertSee($log->tool_name);
    }
}
