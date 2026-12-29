<?php

namespace Tests\Feature;

use App\Contracts\AiServiceInterface;
use App\Mail\BookingCancelledMail;
use App\Mail\BookingConfirmationMail;
use App\Mail\PartnershipApprovalMail;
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
use App\Services\SpreadsheetSalesParser;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BriseProductionFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $legacyCustomer;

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

        Mail::fake();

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
            '*/api/v1/concierge/booking-chat' => Http::response([
                'session_id' => 'test-booking',
                'reply_text' => 'Ruang tersedia, silakan lengkapi nama dan email aktif Anda.',
                'intent' => 'booking_guidance',
                'extracted_slots' => [],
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
                'email_sent' => true,
                'ai_generated' => true,
                'email_subject' => 'Permintaan Pasokan Biji Kopi Arabika Ijen (PO-20261226-001)',
                'message' => 'Alert di-ACC. Agentic AI menyusun dan mengirim email permintaan stok ke mitra pemasok.',
            ], 200),
            '*/api/v1/supply-chain/supplier-confirmed' => Http::response([
                'order_id' => 1,
                'po_code' => 'PO-20261226-001',
                'supplier_name' => 'Kopi Nusantara Ijen',
                'supplier_email' => 'kukuhadjipramuktilaksono@gmail.com',
                'title' => 'Pesan Agentic AI: Kopi Nusantara Ijen Sudah ACC PO PO-20261226-001',
                'message' => 'Kopi Nusantara Ijen sudah ACC untuk memproses permintaan stok PO-20261226-001, dan akan dihubungi kembali melalui email apabila dibutuhkan.',
                'ai_generated' => true,
                'ai_model' => 'NVIDIA NIM (test)',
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
            'phone' => '087855473436',
            'role' => User::ROLE_OWNER,
            'password' => Hash::make('BriseOwner#2026!'),
        ]);

        $this->manager = User::factory()->create([
            'name' => 'Manajer Operasional',
            'email' => 'manager@brise-jember.id',
            'role' => User::ROLE_MANAGER,
            'password' => Hash::make('BriseManager#2026!'),
        ]);

        $this->legacyCustomer = User::factory()->create([
            'name' => 'Pengunjung Lama',
            'email' => 'lama@example.com',
            'role' => User::ROLE_USER,
            'password' => Hash::make('Password123!'),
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
            'email' => 'kukuhadjipramuktilaksono@gmail.com',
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

    public function test_1_staff_only_auth_rbac_isolation_and_visitor_login_removed(): void
    {
        // Visitor registration and customer activity routes no longer exist.
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
        $this->get('/aktivitas-saya')->assertNotFound();

        // Non-staff user cannot authenticate on /login.
        $this->post('/login', [
            'email' => $this->legacyCustomer->email,
            'password' => 'Password123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Guest redirected to login on staff routes.
        foreach (['/manager/dashboard', '/owner/dashboard'] as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }

        // Manager accesses all 6 Manager pages, but receives strict 403 on all Owner routes.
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

        // Owner accesses all Owner & Manager routes including Operasional Ruang.
        foreach ([
            '/owner/dashboard',
            '/owner/command-center',
            '/owner/notifikasi-stok',
            '/owner/keputusan-bisnis',
            '/owner/audit-log',
            '/manager/dashboard',
            '/manager/operasional-ruang',
        ] as $route) {
            $this->actingAs($this->owner)->get($route)->assertOk();
        }
    }

    public function test_2_public_booking_smtp_10min_confirmation_auto_delete_and_staff_cancel(): void
    {
        // Public pages render cleanly without login.
        $this->get('/menu-ai')->assertOk()->assertSee('AI Barista BRISE Jember');
        $this->postJson(route('customer.menu-ai.recommend'), [
            'prompt' => 'Saya mau kopi creamy di bawah 35rb',
        ])->assertOk()->assertJsonPath('recommendations.0.sku', 'MNU-BRS-01');
        $this->get('/booking')->assertOk()->assertSee('Email Aktif');

        $date = now()->addDays(3)->toDateString();

        // 1. Visitor submits booking without login -> AI Agentic immediately records & sends SMTP email.
        $bookResp = $this->postJson(route('customer.booking.chat'), [
            'message' => "Booking 4 orang tanggal {$date} jam 10:00",
            'action' => 'book',
            'date' => $date,
            'time' => '10:00',
            'duration_hours' => 2,
            'party_size' => 4,
            'table_id' => $this->tableSmall->id,
            'customer_name' => 'Kukuh Pengunjung',
            'customer_email' => 'kukuhadji398@gmail.com',
            'contact' => '081200000001',
        ])->assertOk()
            ->assertJsonPath('booking.status', Reservation::STATUS_AWAITING_CONFIRMATION)
            ->assertJsonPath('booking.customer_email', 'kukuhadji398@gmail.com')
            ->assertJsonPath('booking.email_sent', true);

        $bookingCode = (string) $bookResp->json('booking.booking_code');
        $reservation = Reservation::where('booking_code', $bookingCode)->firstOrFail();

        // Confirmation deadline is ~10 minutes from now.
        $this->assertTrue($reservation->confirmation_expires_at->between(now()->addMinutes(9), now()->addMinutes(11)));

        // Capture sent confirmation URL from BookingConfirmationMail.
        $capturedConfirmUrl = null;
        Mail::assertSent(BookingConfirmationMail::class, function (BookingConfirmationMail $mail) use (&$capturedConfirmUrl, $bookingCode): bool {
            if ($mail->hasTo('kukuhadji398@gmail.com') && $mail->reservation->booking_code === $bookingCode) {
                $capturedConfirmUrl = $mail->confirmUrl;

                return true;
            }

            return false;
        });
        $this->assertNotNull($capturedConfirmUrl);

        // 2. Anti double-booking: overlapping booking on the same table while awaiting_confirmation is blocked.
        $bookingService = app(ReservationBookingService::class);
        $conflict = $bookingService->createBooking([
            'customer_name' => 'Tamu Tabrakan',
            'customer_email' => 'other@example.com',
            'party_size' => 4,
            'start_time' => Carbon::parse("{$date} 11:00:00"),
            'end_time' => Carbon::parse("{$date} 13:00:00"),
            'table_id' => $this->tableSmall->id,
        ]);
        $this->assertFalse($conflict['success']);
        $this->assertTrue($conflict['conflict']);

        // 3. Visitor clicks email confirmation button within 10 minutes -> exact confirmation message shown!
        $this->get($capturedConfirmUrl)
            ->assertOk()
            ->assertSee('Reservasi anda telah dikonfirmasi')
            ->assertSee($bookingCode);

        $this->assertSame(Reservation::STATUS_CONFIRMED, $reservation->fresh()->status);
        $this->assertNotNull($reservation->fresh()->confirmed_at);

        // 4. Manager or Owner can still cancel the confirmed booking via Cancel button (tombol batal).
        $this->actingAs($this->manager)
            ->post(route('manager.spaces.reject', $reservation), [
                'rejection_reason' => 'Perawatan mendadak area indoor',
            ])
            ->assertRedirect();

        $this->assertSame(Reservation::STATUS_CANCELLED, $reservation->fresh()->status);
        Mail::assertSent(BookingCancelledMail::class, fn (BookingCancelledMail $m): bool => $m->hasTo('kukuhadji398@gmail.com'));

        // 5. Large group (12 pax) also auto-recorded without Manager approval as long as room is available!
        $res12 = $bookingService->createBooking([
            'customer_name' => 'Rombongan 12',
            'customer_email' => 'kukuhadji398@gmail.com',
            'party_size' => 12,
            'is_vip' => false,
            'start_time' => Carbon::parse("{$date} 14:00:00"),
            'end_time' => Carbon::parse("{$date} 16:00:00"),
            'table_id' => $this->tableMedium->id,
        ]);
        $this->assertTrue($res12['success']);
        $this->assertSame(Reservation::STATUS_AWAITING_CONFIRMATION, $res12['reservation']->status);

        // 6. Auto-delete after 10 minutes without confirmation: AI Agentic permanently deletes booking!
        $expiredReservation = $res12['reservation'];
        $expiredCode = $expiredReservation->booking_code;
        $expiredReservation->update(['confirmation_expires_at' => now()->subMinute()]);

        Artisan::call('brise:cleanup-expired-confirmations');

        $this->assertDatabaseMissing('reservations', ['booking_code' => $expiredCode]);
        $this->assertDatabaseHas('agent_audit_logs', [
            'tool_name' => 'agentic_auto_delete_expired_booking',
            'actor_type' => 'agent',
            'status' => 'success',
        ]);

        // Room MC-01 is immediately available again after auto-delete.
        $rebooked = $bookingService->createBooking([
            'customer_name' => 'Pengunjung Baru',
            'customer_email' => 'kukuhadji398@gmail.com',
            'party_size' => 12,
            'start_time' => Carbon::parse("{$date} 14:00:00"),
            'end_time' => Carbon::parse("{$date} 16:00:00"),
            'table_id' => $this->tableMedium->id,
        ]);
        $this->assertTrue($rebooked['success']);

        // Owner can also cancel any booking via Cancel button.
        $this->actingAs($this->owner)
            ->post(route('manager.spaces.reject', $rebooked['reservation']), [
                'rejection_reason' => 'Dibatalkan oleh Pemilik untuk jadwal khusus',
            ])
            ->assertRedirect();
        $this->assertSame(Reservation::STATUS_CANCELLED, $rebooked['reservation']->fresh()->status);
    }

    public function test_3_manager_weekly_monthly_csv_and_xlsx_import_bom_deduction_and_pos_removed(): void
    {
        // Manual POS kasir endpoint is removed; sales page shows weekly/monthly CSV & XLSX importer only.
        $this->actingAs($this->manager)
            ->post('/manager/penjualan', [])
            ->assertStatus(405);

        $this->actingAs($this->manager)
            ->get(route('manager.sales.index'))
            ->assertOk()
            ->assertSee('Rekap Mingguan (7 Hari)')
            ->assertSee('Rekap Bulanan (28-31 Hari)')
            ->assertDontSee('Input Transaksi Kasir');

        // 1. Template download works for both .xlsx (weekly) and .csv (monthly).
        $xlsxTemplateResp = $this->actingAs($this->manager)
            ->get(route('manager.sales.template', ['format' => 'xlsx', 'period' => 'weekly']))
            ->assertOk();
        $this->assertStringStartsWith("PK\x03\x04", $xlsxTemplateResp->getContent());

        $csvTemplateResp = $this->actingAs($this->manager)
            ->get(route('manager.sales.template', ['format' => 'csv', 'period' => 'monthly']))
            ->assertOk();
        $this->assertStringContainsString('sold_at,menu_sku,quantity,discount_idr,payment_method', $csvTemplateResp->getContent());

        // 2. Weekly CSV import (semicolon delimiter, multi-day daily dates, 1 bad SKU row skipped).
        $d1 = now()->subDays(3)->setTime(10, 0)->toDateTimeString();
        $d2 = now()->subDays(2)->setTime(14, 30)->toDateTimeString();
        $csvContent = "sold_at;menu_sku;quantity;payment_method;discount_idr\n"
            ."{$d1};MNU-BRS-01;3;qris;0\n"
            ."{$d2};MNU-BRS-01;2;tunai;0\n"
            ."{$d2};SKU-TIDAK-ADA;1;cash;0\n";
        $csvFile = UploadedFile::fake()->createWithContent('rekap-mingguan.csv', $csvContent);

        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-preview'), [
                'sales_file' => $csvFile,
                'period_type' => 'weekly',
            ])
            ->assertRedirect(route('manager.sales.index'))
            ->assertSessionHas('sales_csv_preview');

        $csvPreview = session('sales_csv_preview');
        $this->assertSame('CSV', $csvPreview['file_format']);
        $this->assertSame('Mingguan', $csvPreview['period_label']);
        $this->assertCount(2, $csvPreview['valid_rows']);
        $this->assertCount(1, $csvPreview['error_rows']);
        $this->assertSame(2, $csvPreview['unique_days_count']);
        $this->assertTrue($csvPreview['nhits_ready']);

        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-import'), ['skip_duplicates' => 1])
            ->assertRedirect(route('manager.sales.index'));

        // 5x BRISE Signature Latte -> 5*18=90g beans (2000 -> 1910), 5*150=750ml milk (5000 -> 4250).
        $this->assertEquals(1910.0, (float) $this->coffeeBeans->fresh()->current_stock);
        $this->assertEquals(4250.0, (float) $this->milk->fresh()->current_stock);
        $this->assertDatabaseHas('stock_movements', [
            'ingredient_id' => $this->coffeeBeans->id,
            'movement_type' => 'sale_deduction',
        ]);

        // 3. Re-uploading the exact same weekly CSV detects duplicates and skips them safely.
        $dupFile = UploadedFile::fake()->createWithContent('rekap-mingguan-dup.csv', $csvContent);
        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-preview'), [
                'sales_file' => $dupFile,
                'period_type' => 'weekly',
            ])
            ->assertRedirect(route('manager.sales.index'));
        $this->assertSame(2, session('sales_csv_preview')['duplicate_count']);

        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-import'), ['skip_duplicates' => 1])
            ->assertRedirect(route('manager.sales.index'))
            ->assertSessionHas('warning');

        // Stock must remain unchanged after duplicate skip!
        $this->assertEquals(1910.0, (float) $this->coffeeBeans->fresh()->current_stock);
        $this->assertEquals(4250.0, (float) $this->milk->fresh()->current_stock);

        // 4. Monthly XLSX import (real Office Open XML .xlsx binary across multiple days + Excel serial date).
        $parser = app(SpreadsheetSalesParser::class);
        $dayA = now()->subDays(18)->setTime(9, 15);
        $dayB = now()->subDays(10)->setTime(16, 45);
        $dayC = now()->subDays(5)->setTime(19, 0);
        // Compute Excel serial number for dayC (timezone-naive days since 1899-12-30).
        $excelEpoch = Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC');
        $dayCUtcWall = Carbon::createFromFormat('Y-m-d H:i:s', $dayC->format('Y-m-d H:i:s'), 'UTC');
        $serialDayC = round($excelEpoch->diffInSeconds($dayCUtcWall) / 86400, 6);

        $xlsxBinary = $parser->buildXlsxTemplate(
            headers: ['sold_at', 'menu_sku', 'quantity', 'discount_idr', 'payment_method'],
            rows: [
                [$dayA->format('Y-m-d H:i:s'), 'MNU-BRS-01', 2, 0, 'qris'],
                [$dayB->format('d/m/Y H:i'), 'MNU-BRS-01', 1, 0, 'debit'],
                [$serialDayC, 'MNU-BRS-01', 2, 0, 'transfer'],
            ],
            sheetTitle: 'Rekap Bulanan',
        );
        $xlsxFile = UploadedFile::fake()->createWithContent('rekap-bulanan.xlsx', $xlsxBinary);

        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-preview'), [
                'sales_file' => $xlsxFile,
                'period_type' => 'monthly',
            ])
            ->assertRedirect(route('manager.sales.index'));

        $xlsxPreview = session('sales_csv_preview');
        $this->assertSame('XLSX', $xlsxPreview['file_format']);
        $this->assertSame('Bulanan', $xlsxPreview['period_label']);
        $this->assertCount(3, $xlsxPreview['valid_rows']);
        $this->assertCount(0, $xlsxPreview['error_rows']);
        $this->assertSame(3, $xlsxPreview['unique_days_count']);
        $this->assertTrue($xlsxPreview['nhits_ready']);

        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-import'), ['skip_duplicates' => 1])
            ->assertRedirect(route('manager.sales.index'))
            ->assertSessionHas('success');

        // +5 more Signature Latte -> -90g beans (1910 -> 1820), -750ml milk (4250 -> 3500).
        $this->assertEquals(1820.0, (float) $this->coffeeBeans->fresh()->current_stock);
        $this->assertEquals(3500.0, (float) $this->milk->fresh()->current_stock);

        // 5. Single-day aggregated file uploaded as Weekly triggers N-HiTS daily distribution warning.
        $singleDayCsv = "sold_at,menu_sku,quantity,discount_idr,payment_method\n"
            .now()->subDay()->format('Y-m-d 12:00:00').",MNU-BRS-01,25,0,qris\n";
        $singleDayFile = UploadedFile::fake()->createWithContent('agregat-1-hari.csv', $singleDayCsv);
        $this->actingAs($this->manager)
            ->post(route('manager.sales.csv-preview'), [
                'sales_file' => $singleDayFile,
                'period_type' => 'weekly',
            ])
            ->assertRedirect(route('manager.sales.index'));
        $singlePreview = session('sales_csv_preview');
        $this->assertFalse($singlePreview['nhits_ready']);
        $this->assertNotEmpty($singlePreview['nhits_warnings']);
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
            'confirmation_expires_at' => now()->addHours(24),
        ]);

        // Manager cannot ACC / dispatch stock alert PO (Owner-only Tier 3).
        $this->actingAs($this->manager)
            ->post(route('owner.stock-alerts.dispatch', $order))
            ->assertForbidden();

        // Owner sees draft alert on dashboard with ACC button and approves dispatch.
        $this->actingAs($this->owner)
            ->get(route('owner.dashboard'))
            ->assertOk()
            ->assertSee('ACC Alert');

        $this->actingAs($this->owner)
            ->post(route('owner.stock-alerts.dispatch', $order), ['note' => 'Prioritas pengiriman pagi'])
            ->assertRedirect();

        $order->update(['status' => SupplierOrder::STATUS_SENT_BY_AI]);

        $this->actingAs($this->owner)
            ->get(route('owner.po.print', $order))
            ->assertOk()
            ->assertSee('PO-20261226-001');

        // 1-click supplier email confirmation (GET /mitra/konfirmasi/{token}) within 1x24h:
        // Immediately ACCs the PO, renders exact confirmation text + Owner WhatsApp 087855473436,
        // and posts AI Agentic confirmation message visible on Owner dashboard & stock alerts page!
        $this->get(route('supplier.confirm.show', $plainToken))
            ->assertOk()
            ->assertSee('Permintaan stock sudah kamu acc, silahkan hubungi owner pada nomer berikut apabila ada yang ingin disampaikan untuk koordinasi lanjut')
            ->assertSee('087855473436')
            ->assertSee('PO-20261226-001');

        $this->assertSame(SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER, $order->fresh()->status);
        $this->assertSame(StockAlert::STATUS_CONFIRMED_BY_SUPPLIER, $alert->fresh()->status);

        $this->assertDatabaseHas('notifications', [
            'role_target' => User::ROLE_OWNER,
            'type' => 'supplier_confirmed',
        ]);

        $this->actingAs($this->owner)
            ->get(route('owner.dashboard'))
            ->assertOk()
            ->assertSee('Kopi Nusantara Ijen sudah ACC untuk memproses permintaan stok PO-20261226-001')
            ->assertSee('akan dihubungi kembali melalui email apabila dibutuhkan');

        $this->actingAs($this->owner)
            ->get(route('owner.stock-alerts.index', ['selected' => $alert->id]))
            ->assertOk()
            ->assertSee('Pesan Agentic AI untuk Pemilik')
            ->assertSee('Kopi Nusantara Ijen sudah ACC');

        // Optional follow-up note via POST remains supported.
        $this->post(route('supplier.confirm.respond', $plainToken), [
            'decision' => 'confirm',
            'note' => 'Siap kirim besok pukul 09.00 WIB.',
        ])->assertRedirect(route('supplier.confirm.show', $plainToken));

        $this->assertSame(SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER, $order->fresh()->status);

        // Manager records physical goods receiving -> resolves stock alert and increments inventory.
        $this->actingAs($this->manager)
            ->post(route('manager.inventory.po.receive', $order))
            ->assertRedirect();

        $this->assertSame(SupplierOrder::STATUS_DELIVERED, $order->fresh()->status);
        $this->assertSame(StockAlert::STATUS_RESOLVED, $alert->fresh()->status);
        $this->assertEquals(7000.0, (float) $this->coffeeBeans->fresh()->current_stock);

        // Test 1x24h supplier PO expiry cleanup -> marks expired_unconfirmed and reopens alert to Owner.
        $expiredToken = 'expired-token-po-supplier-24h';
        $alert2 = StockAlert::create([
            'alert_code' => 'ALT-TEST-EXP-02',
            'forecast_run_id' => $run->id,
            'ingredient_id' => $this->milk->id,
            'projected_demand_30d' => 15000,
            'projected_demand_q90' => 18000,
            'current_stock_snapshot' => 5000,
            'rop_suggested' => 8000,
            'projected_stockout_date' => now()->addDays(4)->toDateString(),
            'recommended_order_qty' => 10000,
            'severity' => 'warning',
            'status' => StockAlert::STATUS_PO_DISPATCHED,
            'notified_owner_at' => now(),
        ]);
        $expiredOrder = SupplierOrder::create([
            'po_code' => 'PO-20261228-EXP',
            'supplier_id' => $this->primarySupplier->id,
            'stock_alert_id' => $alert2->id,
            'items' => [['ingredient_sku' => $this->milk->sku, 'ingredient_name' => $this->milk->name, 'quantity' => 5000, 'unit' => 'ml', 'unit_cost_idr' => 24, 'subtotal_idr' => 120000]],
            'total_idr' => 120000,
            'expected_delivery_date' => now()->addDays(2)->toDateString(),
            'status' => SupplierOrder::STATUS_SENT_BY_AI,
            'confirmation_token_hash' => hash('sha256', $expiredToken),
            'confirmation_expires_at' => now()->subMinute(),
        ]);

        Artisan::call('brise:cleanup-expired-confirmations');
        $this->assertSame(SupplierOrder::STATUS_EXPIRED_UNCONFIRMED, $expiredOrder->fresh()->status);
        $this->assertSame(StockAlert::STATUS_NOTIFIED_OWNER, $alert2->fresh()->status);

        $this->get(route('supplier.confirm.show', $expiredToken))
            ->assertOk()
            ->assertSee('sudah kedaluwarsa')
            ->assertSee('087855473436');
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
            Cache::forget('brise.ai_health.fastapi');
            $this->app->forgetInstance(AiServiceInterface::class);
            $setupFake();

            $this->actingAs($this->manager)
                ->get(route('manager.forecasts.index'))
                ->assertOk()
                ->assertSee('NHITS-LAST-KNOWN');

            $this->actingAs($this->manager)
                ->post(route('manager.forecasts.run'), ['horizon_days' => 30])
                ->assertRedirect()
                ->assertSessionHas('warning');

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

    public function test_6_partnership_pending_owner_then_48h_email_confirmation_expiry_and_audit_log(): void
    {
        Storage::fake('public');

        // 1. Visitor submits business sponsorship proposal WITHOUT login -> recorded as pending Owner confirmation, NO approval email sent yet.
        $pdf = UploadedFile::fake()->create('proposal-sponsor.pdf', 120, 'application/pdf');
        $this->post(route('customer.partnership.store'), [
            'organization_name' => 'PT Nusantara Roastery',
            'contact_name' => 'Kukuh Adji',
            'contact_email' => 'kukuh.23103@mhs.unesa.ac.id',
            'contact_phone' => '081355551111',
            'company_profile_url' => 'https://nusantararoastery.co.id',
            'event_title' => 'Sponsorship Program Musik & Co-Branding 2027',
            'event_type' => PartnershipInquiry::TYPE_SPONSORSHIP,
            'partnership_duration' => '6 bulan',
            'requested_date' => now()->addDays(6)->toDateString(),
            'budget_idr' => 15000000,
            'revenue_share_scheme' => 'Co-branding & aktivasi booth bulanan',
            'sponsorship_tier' => 'Gold Sponsor',
            'brand_benefit' => 'Logo di kemasan cup & media sosial',
            'target_audience' => 'Mahasiswa dan pekerja kreatif Jember',
            'description' => 'Penawaran sponsorship dana dan produk kopi premium selama 6 bulan penuh bersama BRISE Jember.',
            'proposal_file' => $pdf,
        ])->assertRedirect(route('customer.partnership'));

        $inquiry = PartnershipInquiry::firstOrFail();
        $this->assertSame(PartnershipInquiry::STATUS_PENDING_DECISION, $inquiry->status);
        $this->assertSame(PartnershipInquiry::TYPE_SPONSORSHIP, $inquiry->event_type);
        $this->assertSame('Sponsorship', $inquiry->partnershipTypeLabel());
        $this->assertSame('kukuh.23103@mhs.unesa.ac.id', $inquiry->contact_email);
        $this->assertSame('Gold Sponsor', $inquiry->businessDetails()['sponsorship_tier'] ?? null);
        $this->assertSame('https://nusantararoastery.co.id', $inquiry->businessParam('company_profile_url'));
        Storage::disk('public')->assertExists($inquiry->proposal_pdf_path);
        Mail::assertNotSent(PartnershipApprovalMail::class);

        // 1b. Old event-booking type must be rejected by business partnership validation.
        $this->post(route('customer.partnership.store'), [
            'organization_name' => 'Komunitas Lama',
            'contact_name' => 'Tester',
            'contact_email' => 'tester@example.com',
            'contact_phone' => '081200009999',
            'event_title' => 'Acara Nonton Bareng',
            'event_type' => 'community_screening',
            'description' => 'Ini seharusnya menggunakan halaman booking tempat, bukan pengajuan kerja sama bisnis.',
        ])->assertSessionHasErrors(['event_type']);

        // 1c. Supplier, Investor, and Open Tenant submissions must work cleanly and enforce category-specific required fields.
        $this->post(route('customer.partnership.store'), [
            'organization_name' => 'CV Kopi Ijen',
            'contact_name' => 'Budi',
            'contact_email' => 'supplier@example.com',
            'contact_phone' => '081211112222',
            'event_title' => 'Pasokan Biji Kopi Arabika',
            'event_type' => PartnershipInquiry::TYPE_SUPPLIER,
            'description' => 'Penawaran pasokan biji kopi arabika Ijen langsung dari roastery.',
        ])->assertSessionHasErrors(['supply_category']);

        $this->post(route('customer.partnership.store'), [
            'organization_name' => 'CV Kopi Ijen',
            'contact_name' => 'Budi',
            'contact_email' => 'supplier@example.com',
            'contact_phone' => '081211112222',
            'event_title' => 'Pasokan Biji Kopi Arabika',
            'event_type' => PartnershipInquiry::TYPE_SUPPLIER,
            'supply_category' => 'Biji Kopi Arabika',
            'unit_price_range' => 'Rp 145.000 / kg',
            'moq_and_capacity' => 'MOQ 20 kg, maks 250 kg/bulan',
            'lead_time_days' => 2,
            'budget_idr' => 12000000,
            'description' => 'Penawaran pasokan biji kopi arabika Ijen langsung dari roastery dengan pengiriman rutin mingguan.',
        ])->assertRedirect(route('customer.partnership'));

        $supplierInquiry = PartnershipInquiry::where('event_type', PartnershipInquiry::TYPE_SUPPLIER)->firstOrFail();
        $this->assertSame('Biji Kopi Arabika', $supplierInquiry->businessDetails()['supply_category']);
        $this->assertSame(2, $supplierInquiry->businessDetails()['lead_time_days']);

        $this->post(route('customer.partnership.store'), [
            'organization_name' => 'Jember Capital',
            'contact_name' => 'Siti',
            'contact_email' => 'investor@example.com',
            'contact_phone' => '081233334444',
            'event_title' => 'Investasi Ekspansi Cabang Kedua',
            'event_type' => PartnershipInquiry::TYPE_INVESTOR,
            'investment_scheme' => 'Bagi hasil 60:40',
            'expected_roi' => '15% per tahun',
            'budget_idr' => 250000000,
            'description' => 'Minat pendanaan ekspansi gerai kedua BRISE di kawasan kampus Jember.',
        ])->assertRedirect(route('customer.partnership'));

        $this->post(route('customer.partnership.store'), [
            'organization_name' => 'Manis Bakery',
            'contact_name' => 'Rina',
            'contact_email' => 'tenant@example.com',
            'contact_phone' => '081255556666',
            'event_title' => 'Open Tenant Dessert Booth',
            'event_type' => PartnershipInquiry::TYPE_OPEN_TENANT,
            'tenant_product_type' => 'Artisanal Dessert & Pastry',
            'booth_size_needs' => '2x2 m outdoor, listrik 900W',
            'operational_hours' => '15.00 - 22.00 WIB',
            'budget_idr' => 2500000,
            'description' => 'Pengajuan pembukaan booth dessert di area outdoor BRISE Jember.',
        ])->assertRedirect(route('customer.partnership'));

        // Manager cannot approve partnership (Owner-only Tier 3 hard-gate).
        $this->actingAs($this->manager)
            ->post(route('owner.decisions.partnership', $inquiry), ['decision' => 'approve'])
            ->assertForbidden();

        // 2. Owner approves business partnership WITH optional meeting/tenant room hold -> status becomes approved_awaiting_confirmation (48h) & SMTP email sent!
        $this->actingAs($this->owner)
            ->post(route('owner.decisions.partnership', $inquiry), [
                'decision' => 'approve',
                'lock_room' => 1,
                'table_id' => $this->tableVip->id,
                'start_hour' => '18:00',
                'end_hour' => '21:00',
            ])
            ->assertRedirect(route('owner.decisions.index'));

        $inquiry->refresh();
        $this->assertSame(PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION, $inquiry->status);
        $this->assertTrue($inquiry->confirmation_expires_at->between(now()->addHours(47), now()->addHours(49)));

        // 2b. Owner can also approve Supplier proposal WITHOUT locking any room.
        $this->actingAs($this->owner)
            ->post(route('owner.decisions.partnership', $supplierInquiry), [
                'decision' => 'approve',
                'lock_room' => 0,
            ])
            ->assertRedirect(route('owner.decisions.index'));
        $this->assertSame(PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION, $supplierInquiry->fresh()->status);
        $this->assertArrayNotHasKey('locked_booking_code', $supplierInquiry->fresh()->extracted_params ?? []);

        $heldCode = $inquiry->extracted_params['locked_booking_code'] ?? null;
        $this->assertNotNull($heldCode);
        $heldReservation = Reservation::where('booking_code', $heldCode)->firstOrFail();
        $this->assertSame(Reservation::STATUS_AWAITING_CONFIRMATION, $heldReservation->status);

        $partnerConfirmUrl = null;
        Mail::assertSent(PartnershipApprovalMail::class, function (PartnershipApprovalMail $mail) use (&$partnerConfirmUrl, $inquiry): bool {
            if ($mail->hasTo('kukuh.23103@mhs.unesa.ac.id') && $mail->inquiry->id === $inquiry->id) {
                $partnerConfirmUrl = $mail->confirmUrl;

                return true;
            }

            return false;
        });
        $this->assertNotNull($partnerConfirmUrl);

        // 3. Applicant clicks confirmation button within 2x24h -> partnership & held room both become confirmed!
        $this->get($partnerConfirmUrl)
            ->assertOk()
            ->assertSee('Pengajuan kerja sama Anda telah dikonfirmasi')
            ->assertSee($inquiry->inquiry_code);

        $this->assertSame(PartnershipInquiry::STATUS_CONFIRMED, $inquiry->fresh()->status);
        $this->assertNotNull($inquiry->fresh()->partner_confirmed_at);
        $this->assertSame(Reservation::STATUS_CONFIRMED, $heldReservation->fresh()->status);

        // 4. Test 2x24h expiration: overdue unconfirmed partnership becomes expired and releases held room!
        $overdueInquiry = PartnershipInquiry::create([
            'inquiry_code' => 'PRT-OVERDUE-01',
            'organization_name' => 'Tenant Kedaluwarsa',
            'contact_name' => 'Tester',
            'contact_email' => 'kukuh.23103@mhs.unesa.ac.id',
            'contact_phone' => '081200000011',
            'event_title' => 'Tenant Tidak Dikonfirmasi',
            'event_type' => PartnershipInquiry::TYPE_OPEN_TENANT,
            'requested_date' => now()->addDays(9)->toDateString(),
            'description' => 'Pengujian batas waktu 2x24 jam kerja sama bisnis.',
            'status' => PartnershipInquiry::STATUS_PENDING_DECISION,
        ]);

        $this->actingAs($this->owner)
            ->post(route('owner.decisions.partnership', $overdueInquiry), [
                'decision' => 'approve',
                'lock_room' => 1,
                'table_id' => $this->tableMedium->id,
                'start_hour' => '15:00',
                'end_hour' => '17:00',
            ])
            ->assertRedirect();

        $overdueInquiry->refresh();
        $overdueBookingCode = $overdueInquiry->extracted_params['locked_booking_code'];
        $overdueInquiry->update(['confirmation_expires_at' => now()->subHour()]);

        Artisan::call('brise:cleanup-expired-confirmations');

        $this->assertSame(PartnershipInquiry::STATUS_EXPIRED, $overdueInquiry->fresh()->status);
        $this->assertDatabaseMissing('reservations', ['booking_code' => $overdueBookingCode]);

        // 5. Owner updates guardrail business rule.
        $rule = BusinessRule::where('key', 'plafon_po_idr')->firstOrFail();
        $this->actingAs($this->owner)
            ->put(route('owner.decisions.rules.update', $rule), [
                'rule_value' => 18000000,
                'description' => 'Penyesuaian plafon musim ramai kampus.',
            ])
            ->assertRedirect(route('owner.decisions.index'));

        $this->assertSame(18000000, (int) $rule->fresh()->value['amount']);

        // 6. Audit logs remain strictly read-only.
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
