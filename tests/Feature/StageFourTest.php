<?php

namespace Tests\Feature;

use App\Models\AgentActionProposal;
use App\Models\AgentMemory;
use App\Models\BusinessRule;
use App\Models\CafeTable;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StageFourTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private CafeTable $smallTable;

    private CafeTable $mediumTable;

    private CafeTable $vipRoom;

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
            'key' => 'max_auto_party_size',
            'label' => 'Max Auto Party Size',
            'value' => ['guests' => 6],
            'value_type' => 'integer',
        ]);

        $this->smallTable = CafeTable::create([
            'code' => 'IN-03',
            'name' => 'Indoor 03 - Meja Tengah',
            'capacity' => 4,
            'area' => 'indoor',
            'status' => 'available',
        ]);

        $this->mediumTable = CafeTable::create([
            'code' => 'MC-01',
            'name' => 'Meeting Corner A',
            'capacity' => 10,
            'area' => 'meeting_corner',
            'status' => 'available',
        ]);

        $this->vipRoom = CafeTable::create([
            'code' => 'MC-02',
            'name' => 'Meeting Corner VIP',
            'capacity' => 16,
            'area' => 'meeting_corner',
            'status' => 'available',
        ]);
    }

    public function test_public_portal_accessible_without_login_and_has_least_privilege(): void
    {
        $this->get('/portal')
            ->assertOk()
            ->assertSee('Reservasi Meja')
            ->assertSee('Ajukan Kemitraan')
            ->assertDontSee('Purchase Order')
            ->assertDontSee('current_stock');

        $this->get('/portal/kemitraan')->assertOk();
        $this->get('/portal/reservasi')->assertOk();

        // Internal pages must remain protected
        $this->get('/partnerships')->assertRedirect('/login');
        $this->get('/reservations')->assertRedirect('/login');
    }

    public function test_public_partnership_submission_sanitizes_input_computes_fit_score_and_queues_tier2_proposal(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent(
            'proposal-komunitas.txt',
            "Rencana acara literasi kopi 25 peserta dengan kebutuhan proyektor dan paket coffee break."
        );

        $response = $this->post('/portal/kemitraan', [
            'organization_name' => '<b>Komunitas Kopi Jember</b>',
            'contact_name' => '<script>alert(1)</script>Rina Sari',
            'contact_email' => 'rina@kopijember.id',
            'contact_phone' => '081234567890',
            'event_title' => 'Diskusi Seduh Manual & UMKM',
            'event_type' => 'workshop',
            'requested_date' => now()->addDays(5)->toDateString(),
            'guests_estimate' => 25,
            'budget_idr' => 2500000,
            'space_needs' => 'Meeting Corner VIP + Proyektor',
            'revenue_share_scheme' => 'Minimum order Rp 100.000/peserta',
            'description' => '<p>Acara diskusi santai dan workshop seduh manual selama 3 jam.</p>',
            'proposal_file' => $file,
        ]);

        $response->assertRedirect('/portal/kemitraan');
        $response->assertSessionHas('partnership_ticket');

        $inquiry = PartnershipInquiry::firstOrFail();
        $this->assertSame('Komunitas Kopi Jember', $inquiry->organization_name);
        $this->assertStringNotContainsString('<script>', $inquiry->contact_name);
        $this->assertStringContainsString('Rencana acara literasi kopi', $inquiry->description);
        $this->assertSame('clarification_pending', $inquiry->status);
        $this->assertNotNull($inquiry->fit_score);

        $this->assertDatabaseHas('agent_action_proposals', [
            'proposal_type' => 'partnership_reply',
            'tier' => 2,
            'status' => AgentActionProposal::STATUS_PENDING_APPROVAL,
        ]);
    }

    public function test_reservation_agent_applies_3_tier_rules_and_prevents_double_booking(): void
    {
        $date = now()->addDays(2)->toDateString();

        // 1. Party <= 6 (non-VIP) -> auto-confirmed (Tier 1)
        $res1 = $this->postJson('/portal/reservasi/chat', [
            'message' => 'Booking 4 orang',
            'action' => 'book',
            'date' => $date,
            'time' => '19:00',
            'duration_hours' => 2,
            'party_size' => 4,
            'table_id' => $this->smallTable->id,
            'customer_name' => 'Budi Santoso',
            'contact' => '081200011122',
            'is_vip' => false,
        ]);

        $res1->assertOk()
            ->assertJsonPath('booking.status', 'confirmed')
            ->assertJsonPath('booking.tier', 1);

        // 2. Overlapping booking on same table -> MUST be blocked (0 double booking)
        $resConflict = $this->postJson('/portal/reservasi/chat', [
            'message' => 'Booking 3 orang jam sama',
            'action' => 'book',
            'date' => $date,
            'time' => '20:00',
            'duration_hours' => 2,
            'party_size' => 3,
            'table_id' => $this->smallTable->id,
            'customer_name' => 'Siti Aminah',
            'contact' => '081299988877',
            'is_vip' => false,
        ]);

        $resConflict->assertOk()
            ->assertJsonPath('booking', null);

        $this->assertSame(1, Reservation::where('table_id', $this->smallTable->id)->count());

        // 3. Party 7-15 -> pending_approval (Tier 2)
        $res2 = $this->postJson('/portal/reservasi/chat', [
            'message' => 'Booking 10 orang',
            'action' => 'book',
            'date' => $date,
            'time' => '14:00',
            'duration_hours' => 2,
            'party_size' => 10,
            'table_id' => $this->mediumTable->id,
            'customer_name' => 'Tim KKN UNEJ',
            'contact' => '081355566677',
            'is_vip' => false,
        ]);

        $res2->assertOk()
            ->assertJsonPath('booking.status', 'pending_approval')
            ->assertJsonPath('booking.tier', 2);

        // 4. Party > 15 or VIP -> escalated (no auto-lock)
        $res3 = $this->postJson('/portal/reservasi/chat', [
            'message' => 'Booking 18 orang VIP',
            'action' => 'book',
            'date' => $date,
            'time' => '18:00',
            'duration_hours' => 3,
            'party_size' => 18,
            'customer_name' => 'Dekanat FEB UNEJ',
            'contact' => '081122334455',
            'is_vip' => true,
        ]);

        $res3->assertOk()
            ->assertJsonPath('booking.status', 'escalated');
    }

    public function test_partnership_triage_enforces_tier2_manager_and_tier3_owner_hard_gate(): void
    {
        $inquiry = PartnershipInquiry::create([
            'inquiry_code' => 'PRT-202612-T01',
            'organization_name' => 'Komunitas Fotografi Jember',
            'contact_name' => 'Bagas',
            'contact_email' => 'bagas@kfj.id',
            'contact_phone' => '081233344455',
            'event_title' => 'Pameran & Diskusi Foto Jalanan',
            'event_type' => 'workshop',
            'description' => 'Pameran mini dan diskusi sore hari untuk 15 peserta.',
            'requested_date' => now()->addDays(6)->toDateString(),
            'guests_estimate' => 15,
            'budget_idr' => 1500000,
            'status' => 'clarification_pending',
            'fit_score' => 88.5,
            'draft_reply' => 'Halo Bagas, ruang kami tersedia.',
        ]);

        // Store Manager CAN send Tier 2 clarification
        $this->actingAs($this->manager)
            ->post("/partnerships/{$inquiry->id}/clarification", [
                'draft_reply' => 'Halo Bagas, Meeting Corner VIP tersedia. Mohon konfirmasi jam acara.',
            ])
            ->assertRedirect('/partnerships');

        $inquiry->refresh();
        $this->assertSame('pending_decision', $inquiry->status);

        // Store Manager CANNOT execute Tier 3 final decision (403 Forbidden)
        $this->actingAs($this->manager)
            ->post("/partnerships/{$inquiry->id}/decide", [
                'decision' => 'approve',
                'lock_room' => '1',
                'table_id' => $this->vipRoom->id,
                'start_hour' => '18:00',
                'end_hour' => '21:00',
            ])
            ->assertForbidden();

        // Owner CAN execute Tier 3 final approval & lock room
        $this->actingAs($this->owner)
            ->post("/partnerships/{$inquiry->id}/decide", [
                'decision' => 'approve',
                'lock_room' => '1',
                'table_id' => $this->vipRoom->id,
                'start_hour' => '18:00',
                'end_hour' => '21:00',
            ])
            ->assertRedirect('/partnerships');

        $inquiry->refresh();
        $this->assertSame('approved', $inquiry->status);
        $this->assertDatabaseHas('reservations', [
            'table_id' => $this->vipRoom->id,
            'status' => 'confirmed',
            'tier' => 3,
        ]);
    }

    public function test_internal_reservations_page_and_quick_actions_work_and_record_rejection_memory(): void
    {
        $reservation = Reservation::create([
            'booking_code' => 'RSV-TEST01',
            'customer_name' => 'Grup 10 Orang',
            'contact' => '081277788899',
            'table_id' => $this->mediumTable->id,
            'start_time' => now()->addDays(3)->setTime(15, 0),
            'end_time' => now()->addDays(3)->setTime(17, 0),
            'party_size' => 10,
            'status' => 'pending_approval',
            'tier' => 2,
            'is_vip' => false,
        ]);

        $this->actingAs($this->manager)
            ->get('/reservations')
            ->assertOk()
            ->assertSee('RSV-TEST01')
            ->assertSee('Visualisasi Okupansi Slot Meja');

        $this->actingAs($this->manager)
            ->post("/reservations/{$reservation->id}/confirm")
            ->assertRedirect();

        $this->assertSame('confirmed', $reservation->fresh()->status);

        $reservation2 = Reservation::create([
            'booking_code' => 'RSV-TEST02',
            'customer_name' => 'Grup Tolak',
            'contact' => '081277788800',
            'table_id' => $this->mediumTable->id,
            'start_time' => now()->addDays(4)->setTime(15, 0),
            'end_time' => now()->addDays(4)->setTime(17, 0),
            'party_size' => 12,
            'status' => 'pending_approval',
            'tier' => 2,
            'is_vip' => false,
        ]);

        $this->actingAs($this->manager)
            ->post("/reservations/{$reservation2->id}/reject", [
                'rejection_reason' => 'Ruangan sedang dipakai untuk maintenance AC.',
            ])
            ->assertRedirect();

        $this->assertSame('cancelled', $reservation2->fresh()->status);
        $this->assertDatabaseHas('agent_memories', [
            'category' => 'rejection_reason',
            'reference_type' => 'reservation',
            'reference_id' => $reservation2->id,
        ]);
        $this->assertGreaterThan(0, AgentMemory::count());
    }
}
