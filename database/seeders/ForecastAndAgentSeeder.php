<?php

namespace Database\Seeders;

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
use Illuminate\Database\Seeder;

class ForecastAndAgentSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::where('email', 'owner@brise.id')->first();
        $manager = User::where('email', 'manager@brise.id')->first();

        // 1. Business Rules (Guardrails)
        $rules = [
            [
                'key' => 'plafon_po_idr',
                'label' => 'Plafon Maksimal PO Otomatis / Sekali Terbit (IDR)',
                'value' => ['amount' => 15000000],
                'value_type' => 'integer',
                'description' => 'Batas nilai Purchase Order per pengajuan yang wajib ditinjau Owner.',
            ],
            [
                'key' => 'min_promo_margin_pct',
                'label' => 'Margin Minimum Promo (%)',
                'value' => ['percentage' => 35.0],
                'value_type' => 'decimal',
                'description' => 'Draf promo/bundling dengan margin di bawah batas ini ditolak oleh guardrail.',
            ],
            [
                'key' => 'max_auto_party_size',
                'label' => 'Batas Maksimal Reservasi Otomatis (Tingkat 1)',
                'value' => ['guests' => 6],
                'value_type' => 'integer',
                'description' => 'Reservasi <= 6 orang diproses otomatis; 7-15 orang ke Tingkat 2; > 15 / VIP eskalasi.',
            ],
            [
                'key' => 'default_lead_time_days',
                'label' => 'Lead Time Pemasok Default (Hari)',
                'value' => ['days' => 2],
                'value_type' => 'integer',
                'description' => 'Digunakan untuk kalkulasi Reorder Point (ROP) apabila pemasok belum memiliki lead time khusus.',
            ],
        ];

        foreach ($rules as $rule) {
            BusinessRule::updateOrCreate(
                ['key' => $rule['key']],
                array_merge($rule, ['updated_by' => $owner?->id])
            );
        }

        // 2. Forecast Run + 14-day Forecast Results (including 1 low_confidence ingredient)
        $run = ForecastRun::updateOrCreate(
            ['run_code' => 'FCR-20261218-001'],
            [
                'horizon_days' => 14,
                'model_used' => 'N-HiTS + LightGBM Quantile Ensemble',
                'wape' => 0.1140,
                'mae' => 185400.0000,
                'confidence_status' => 'high_confidence',
                'status' => 'completed',
                'notes' => 'Peramalan 14 hari ke depan berbasis data historis 75 hari BRISE Coffee Shop Jember.',
                'run_at' => now()->subHours(2),
            ]
        );

        $milk = Ingredient::where('sku', 'ING-MLK-03')->first();
        $vanillaSyrup = Ingredient::where('sku', 'ING-VNL-07')->first();
        $arabica = Ingredient::where('sku', 'ING-ARB-01')->first();

        for ($day = 1; $day <= 14; $day++) {
            $date = now()->addDays($day)->toDateString();
            $isWeekend = now()->addDays($day)->isFriday() || now()->addDays($day)->isSaturday() || now()->addDays($day)->isSunday();
            $baseRev = $isWeekend ? 4850000 : 3150000;

            ForecastResult::updateOrCreate(
                [
                    'forecast_run_id' => $run->id,
                    'target_type' => 'revenue',
                    'target_id' => null,
                    'forecast_date' => $date,
                ],
                [
                    'q10' => round($baseRev * 0.85, 3),
                    'q50' => $baseRev,
                    'q90' => round($baseRev * 1.18, 3),
                    'rop_suggested' => null,
                    'confidence_status' => 'high_confidence',
                ]
            );

            if ($milk) {
                $q50Milk = $isWeekend ? 4800 : 3100;
                ForecastResult::updateOrCreate(
                    [
                        'forecast_run_id' => $run->id,
                        'target_type' => 'ingredient',
                        'target_id' => $milk->id,
                        'forecast_date' => $date,
                    ],
                    [
                        'q10' => round($q50Milk * 0.88, 3),
                        'q50' => $q50Milk,
                        'q90' => round($q50Milk * 1.15, 3),
                        'rop_suggested' => 15000,
                        'confidence_status' => 'high_confidence',
                    ]
                );
            }

            if ($arabica) {
                $q50Arabica = $isWeekend ? 950 : 620;
                ForecastResult::updateOrCreate(
                    [
                        'forecast_run_id' => $run->id,
                        'target_type' => 'ingredient',
                        'target_id' => $arabica->id,
                        'forecast_date' => $date,
                    ],
                    [
                        'q10' => round($q50Arabica * 0.90, 3),
                        'q50' => $q50Arabica,
                        'q90' => round($q50Arabica * 1.12, 3),
                        'rop_suggested' => 6000,
                        'confidence_status' => 'high_confidence',
                    ]
                );
            }

            if ($vanillaSyrup) {
                // Intentionally low_confidence for Forecast Reliability Gate demo
                $q50Vanilla = $isWeekend ? 420 : 210;
                ForecastResult::updateOrCreate(
                    [
                        'forecast_run_id' => $run->id,
                        'target_type' => 'ingredient',
                        'target_id' => $vanillaSyrup->id,
                        'forecast_date' => $date,
                    ],
                    [
                        'q10' => round($q50Vanilla * 0.55, 3),
                        'q50' => $q50Vanilla,
                        'q90' => round($q50Vanilla * 1.75, 3),
                        'rop_suggested' => 2400,
                        'confidence_status' => 'low_confidence',
                    ]
                );
            }
        }

        // 3. Partnership Inquiries
        PartnershipInquiry::updateOrCreate(
            ['inquiry_code' => 'PRT-202612-001'],
            [
                'organization_name' => 'Komunitas Film Independen Jember (KFIJ)',
                'contact_name' => 'Dimas Aditya',
                'contact_email' => 'dimas@kfij.or.id',
                'contact_phone' => '081357901122',
                'event_title' => 'Screening & Diskusi Film Pendek Akhir Tahun',
                'event_type' => 'community_screening',
                'description' => 'Ingin mengadakan pemutaran 3 film pendek lokal dan diskusi santai di area Meeting Corner VIP atau Outdoor Patio dengan paket konsumsi kopi & pastry.',
                'requested_date' => now()->addDays(10)->toDateString(),
                'guests_estimate' => 30,
                'budget_idr' => 3500000,
                'status' => 'clarification_pending',
                'extracted_params' => [
                    'area_preferred' => 'meeting_corner_vip_or_outdoor',
                    'audio_visual_needed' => true,
                    'catering_package' => 'coffee_break_30_pax',
                ],
                'fit_score' => 86.50,
                'draft_reply' => 'Halo Mas Dimas & tim KFIJ, terima kasih atas minatnya berkolaborasi dengan BRISE Coffee Shop Jember. Untuk tanggal yang diajukan, Meeting Corner VIP + Patio tersedia pukul 18.30–21.30 WIB. Mohon konfirmasi kebutuhan proyektor tambahan dan pilihan paket kopi agar kami siapkan penawaran final.',
            ]
        );

        PartnershipInquiry::updateOrCreate(
            ['inquiry_code' => 'PRT-202612-002'],
            [
                'organization_name' => 'BEM Fakultas Ekonomi Universitas Jember',
                'contact_name' => 'Salsa Nabila',
                'contact_email' => 'salsa.bemfe@unej.ac.id',
                'contact_phone' => '082144556677',
                'event_title' => 'Workshop Digital Marketing UMKM Jember',
                'event_type' => 'workshop',
                'description' => 'Workshop 2 sesi untuk 16 peserta di Meeting Corner VIP hari Sabtu pagi, butuh paket Coffee Break.',
                'requested_date' => now()->addDays(7)->toDateString(),
                'guests_estimate' => 16,
                'budget_idr' => 1200000,
                'status' => 'pending_decision',
                'extracted_params' => [
                    'area_preferred' => 'MC-02',
                    'duration_hours' => 4,
                    'catering_package' => 'Paket Meeting Coffee Break',
                ],
                'fit_score' => 92.00,
                'draft_reply' => 'Halo Kak Salsa, proposal Workshop UMKM cocok dengan kapasitas Meeting Corner VIP kami (16 kursi). Kami siap menyiapkan Paket Meeting Coffee Break untuk 16 peserta.',
            ]
        );

        // 4. Reservations (non-overlapping windows)
        $tables = CafeTable::query()->get()->keyBy('code');

        $reservations = [
            [
                'booking_code' => 'RSV-BRS101',
                'customer_name' => 'Andi Wijaya',
                'contact' => '081233445566',
                'table_id' => $tables['IN-03']->id,
                'start_time' => now()->addDays(1)->setTime(10, 0),
                'end_time' => now()->addDays(1)->setTime(12, 0),
                'party_size' => 4,
                'status' => 'confirmed',
                'tier' => 1,
                'is_vip' => false,
                'notes' => 'Auto-konfirmasi Tingkat 1 (<= 6 orang).',
            ],
            [
                'booking_code' => 'RSV-BRS102',
                'customer_name' => 'Clara Putri & Tim Desain',
                'contact' => '081299887766',
                'table_id' => $tables['MC-01']->id,
                'start_time' => now()->addDays(2)->setTime(14, 0),
                'end_time' => now()->addDays(2)->setTime(17, 0),
                'party_size' => 9,
                'status' => 'pending_approval',
                'tier' => 2,
                'is_vip' => false,
                'notes' => 'Grup 9 orang (Tingkat 2), butuh TV presentasi.',
            ],
            [
                'booking_code' => 'RSV-BRS103',
                'customer_name' => 'Dr. Hendra Kusuma (VIP)',
                'contact' => '081135008899',
                'table_id' => $tables['MC-02']->id,
                'start_time' => now()->addDays(3)->setTime(18, 30),
                'end_time' => now()->addDays(3)->setTime(21, 0),
                'party_size' => 14,
                'status' => 'pending_approval',
                'tier' => 2,
                'is_vip' => true,
                'notes' => 'Tamu VIP dosen UNEJ, eskalasi ke Store Manager.',
            ],
        ];

        foreach ($reservations as $res) {
            Reservation::updateOrCreate(['booking_code' => $res['booking_code']], $res);
        }

        // 5. Agent Action Proposals across tiers & statuses
        $milkSupplier = Supplier::where('code', 'SUP-02')->first();
        $harmoniSupplier = Supplier::where('code', 'SUP-03')->first();

        $proposals = [
            [
                'proposal_code' => 'PRP-202612-001',
                'proposal_type' => 'po',
                'tier' => 3,
                'status' => 'pending_approval',
                'title' => 'Penerbitan PO Susu Segar Pasteurisasi (30 Liter)',
                'summary' => 'Stok Susu Segar (11.500 ml) berada di bawah Reorder Point (15.000 ml). Proyeksi kebutuhan 5 hari ke depan tinggi menjelang akhir pekan.',
                'payload' => [
                    'supplier_id' => $milkSupplier?->id,
                    'supplier_name' => $milkSupplier?->name,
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
                    'expected_delivery_date' => now()->addDays(1)->toDateString(),
                ],
                'confidence_level' => 'high_confidence',
                'is_escalated_by_gate' => false,
                'ai_proposal_ref' => 'ai-run-po-milk-20261218',
                'latency_ms' => 640,
            ],
            [
                'proposal_code' => 'PRP-202612-002',
                'proposal_type' => 'po',
                'tier' => 3,
                'status' => 'pending_approval',
                'title' => 'Penerbitan PO Sirup Vanila Racikan (Dieskalasi Gate)',
                'summary' => 'Stok Sirup Vanila Racikan (1.800 ml) di bawah ROP (2.200 ml). Status peramalan bahan ini low_confidence sehingga persetujuan dinaikkan ke Tingkat 3 (khusus Owner).',
                'payload' => [
                    'supplier_id' => $harmoniSupplier?->id,
                    'supplier_name' => $harmoniSupplier?->name,
                    'items' => [
                        [
                            'ingredient_sku' => 'ING-VNL-07',
                            'ingredient_name' => 'Sirup Vanila Racikan',
                            'quantity' => 5000,
                            'unit' => 'ml',
                            'unit_cost_idr' => 85,
                            'subtotal_idr' => 425000,
                        ],
                    ],
                    'total_idr' => 425000,
                    'expected_delivery_date' => now()->addDays(2)->toDateString(),
                ],
                'confidence_level' => 'low_confidence',
                'is_escalated_by_gate' => true,
                'ai_proposal_ref' => 'ai-run-po-vanilla-20261218',
                'latency_ms' => 710,
            ],
            [
                'proposal_code' => 'PRP-202612-003',
                'proposal_type' => 'promo',
                'tier' => 2,
                'status' => 'pending_approval',
                'title' => 'Draf Promo Bundling "Morning Croissant + Americano"',
                'summary' => 'Rekomendasi bundling pagi (07.00–10.30 WIB) untuk mengoptimalkan stok Butter Croissant agar tidak melewati masa simpan, dengan estimasi margin 56.2%.',
                'payload' => [
                    'promo_name' => 'Morning Croissant + Americano',
                    'menu_skus' => ['MNU-02', 'MNU-12'],
                    'normal_price_idr' => 42000,
                    'bundle_price_idr' => 35000,
                    'estimated_margin_pct' => 56.2,
                    'valid_days' => ['Senin', 'Selasa', 'Rabu', 'Kamis'],
                ],
                'confidence_level' => 'high_confidence',
                'is_escalated_by_gate' => false,
                'ai_proposal_ref' => 'ai-run-promo-morning-20261218',
                'latency_ms' => 520,
            ],
            [
                'proposal_code' => 'PRP-202612-004',
                'proposal_type' => 'partnership_reply',
                'tier' => 2,
                'status' => 'pending_approval',
                'title' => 'Balasan Klarifikasi Awal: Komunitas Film Independen Jember',
                'summary' => 'Draf balasan klarifikasi teknis proyektor dan pilihan paket kopi untuk acara screening 30 orang.',
                'payload' => [
                    'inquiry_code' => 'PRT-202612-001',
                    'recipient_email' => 'dimas@kfij.or.id',
                    'draft_message' => 'Halo Mas Dimas & tim KFIJ, terima kasih atas minatnya berkolaborasi dengan BRISE Coffee Shop Jember. Untuk tanggal yang diajukan, Meeting Corner VIP + Patio tersedia pukul 18.30–21.30 WIB. Mohon konfirmasi kebutuhan proyektor tambahan dan pilihan paket kopi agar kami siapkan penawaran final.',
                ],
                'confidence_level' => 'high_confidence',
                'is_escalated_by_gate' => false,
                'ai_proposal_ref' => 'ai-run-partner-reply-20261218',
                'latency_ms' => 480,
            ],
            [
                'proposal_code' => 'PRP-202612-005',
                'proposal_type' => 'reservation',
                'tier' => 1,
                'status' => 'executed',
                'title' => 'Konfirmasi Otomatis Reservasi RSV-BRS101 (4 Orang)',
                'summary' => 'Reservasi grup kecil <= 6 orang di Indoor 03 terkonfirmasi otomatis tanpa konflik jadwal.',
                'payload' => [
                    'booking_code' => 'RSV-BRS101',
                    'table_code' => 'IN-03',
                    'party_size' => 4,
                ],
                'confidence_level' => 'high_confidence',
                'is_escalated_by_gate' => false,
                'ai_proposal_ref' => 'ai-run-rsv-auto-20261217',
                'decided_by' => null,
                'decided_at' => now()->subDay(),
                'executed_at' => now()->subDay(),
                'latency_ms' => 190,
            ],
            [
                'proposal_code' => 'PRP-202612-006',
                'proposal_type' => 'promo',
                'tier' => 2,
                'status' => 'rejected',
                'title' => 'Draf Diskon 40% Vanilla Oat Latte Akhir Pekan',
                'summary' => 'Ditolak karena menurunkan margin di bawah batas guardrail 35% dan akhir pekan sudah ramai tanpa diskon.',
                'payload' => [
                    'promo_name' => 'Weekend Oat Latte 40% Off',
                    'menu_skus' => ['MNU-05'],
                    'bundle_price_idr' => 19200,
                    'estimated_margin_pct' => 26.5,
                ],
                'confidence_level' => 'medium_confidence',
                'is_escalated_by_gate' => false,
                'rejection_reason' => 'Margin 26.5% di bawah aturan minimum 35%, dan traffic akhir pekan sudah tinggi sehingga tidak perlu diskon agresif.',
                'ai_proposal_ref' => 'ai-run-promo-rejected-20261215',
                'decided_by' => $manager?->id,
                'decided_at' => now()->subDays(3),
                'latency_ms' => 430,
            ],
        ];

        foreach ($proposals as $proposal) {
            AgentActionProposal::updateOrCreate(
                ['proposal_code' => $proposal['proposal_code']],
                $proposal
            );
        }

        // 6. Agent Audit Logs
        if (! AgentAuditLog::query()->exists()) {
            AgentAuditLog::insert([
                [
                    'tool_name' => 'inventory_rop_scanner',
                    'actor_type' => 'agent',
                    'actor_id' => null,
                    'tier' => 1,
                    'input_summary' => json_encode(['scope' => 'all_active_ingredients']),
                    'output_summary' => json_encode(['below_rop_count' => 2, 'skus' => ['ING-MLK-03', 'ING-VNL-07']]),
                    'status' => 'success',
                    'execution_ms' => 145,
                    'created_at' => now()->subHours(2),
                ],
                [
                    'tool_name' => 'forecast_reliability_gate',
                    'actor_type' => 'agent',
                    'actor_id' => null,
                    'tier' => 1,
                    'input_summary' => json_encode(['run_code' => 'FCR-20261218-001']),
                    'output_summary' => json_encode(['escalated_skus' => ['ING-VNL-07'], 'reason' => 'low_confidence']),
                    'status' => 'success',
                    'execution_ms' => 92,
                    'created_at' => now()->subHours(2),
                ],
                [
                    'tool_name' => 'proposal_decision_reject',
                    'actor_type' => 'user',
                    'actor_id' => $manager?->id,
                    'tier' => 2,
                    'input_summary' => json_encode(['proposal_code' => 'PRP-202612-006']),
                    'output_summary' => json_encode(['status' => 'rejected', 'memory_saved' => true]),
                    'status' => 'success',
                    'execution_ms' => 64,
                    'created_at' => now()->subDays(3),
                ],
            ]);
        }

        // 7. Agent Memories (Long-term operational memory)
        if (! AgentMemory::query()->exists()) {
            AgentMemory::insert([
                [
                    'category' => 'rejection_reason',
                    'reference_type' => 'agent_action_proposal',
                    'reference_id' => AgentActionProposal::where('proposal_code', 'PRP-202612-006')->value('id'),
                    'content' => 'Hindari promo diskon besar untuk Vanilla Oat Latte di akhir pekan; margin di bawah 35% dan tingkat kunjungan Jumat-Minggu sudah tinggi.',
                    'metadata' => json_encode(['min_margin_pct' => 35.0]),
                    'created_by' => $manager?->id,
                    'created_at' => now()->subDays(3),
                    'updated_at' => now()->subDays(3),
                ],
                [
                    'category' => 'supplier_pref',
                    'reference_type' => 'supplier',
                    'reference_id' => $milkSupplier?->id,
                    'content' => 'Pengiriman Susu Segar Nusantara paling optimal diterima sebelum pukul 07.00 WIB sebelum jam buka kedai.',
                    'metadata' => json_encode(['preferred_window' => '06:00-07:00']),
                    'created_by' => $owner?->id,
                    'created_at' => now()->subDays(10),
                    'updated_at' => now()->subDays(10),
                ],
                [
                    'category' => 'operational_note',
                    'reference_type' => null,
                    'reference_id' => null,
                    'content' => 'Setiap hari Jumat malam terdapat peningkatan reservasi komunitas mahasiswa UNEJ; prioritaskan alokasi Outdoor Patio dan Meeting Corner.',
                    'metadata' => json_encode(['day_of_week' => 'Friday']),
                    'created_by' => $owner?->id,
                    'created_at' => now()->subDays(7),
                    'updated_at' => now()->subDays(7),
                ],
            ]);
        }
    }
}
