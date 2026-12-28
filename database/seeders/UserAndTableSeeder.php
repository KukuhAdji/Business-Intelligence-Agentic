<?php

namespace Database\Seeders;

use App\Models\BusinessRule;
use App\Models\CafeTable;
use Illuminate\Database\Seeder;

class UserAndTableSeeder extends Seeder
{
    public function run(): void
    {
        $tables = [
            ['code' => 'IN-01', 'name' => 'Indoor 01 - Dekat Bar', 'capacity' => 2, 'area' => 'indoor', 'status' => 'available', 'notes' => 'Cocok untuk solo/duo kerja santai, dekat stopkontak.'],
            ['code' => 'IN-02', 'name' => 'Indoor 02 - Sudut Jendela', 'capacity' => 2, 'area' => 'indoor', 'status' => 'available', 'notes' => 'Pencahayaan alami menghadap Jalan Kalimantan.'],
            ['code' => 'IN-03', 'name' => 'Indoor 03 - Meja Tengah', 'capacity' => 4, 'area' => 'indoor', 'status' => 'available', 'notes' => 'Area AC utama untuk diskusi kecil.'],
            ['code' => 'IN-04', 'name' => 'Indoor 04 - Sofa Lounge', 'capacity' => 4, 'area' => 'indoor', 'status' => 'available', 'notes' => 'Sofa nyaman untuk obrolan santai.'],
            ['code' => 'OUT-01', 'name' => 'Outdoor 01 - Teras Depan', 'capacity' => 4, 'area' => 'outdoor', 'status' => 'available', 'notes' => 'Area terbuka menghadap teras depan.'],
            ['code' => 'OUT-02', 'name' => 'Outdoor 02 - Taman Belakang', 'capacity' => 6, 'area' => 'outdoor', 'status' => 'available', 'notes' => 'Teduh di bawah kanopi, cocok untuk grup sore.'],
            ['code' => 'OUT-03', 'name' => 'Outdoor 03 - Patio Panjang', 'capacity' => 6, 'area' => 'outdoor', 'status' => 'available', 'notes' => 'Dapat digabung untuk kegiatan komunitas.'],
            ['code' => 'MC-01', 'name' => 'Meeting Corner A', 'capacity' => 10, 'area' => 'meeting_corner', 'status' => 'available', 'notes' => 'Dilengkapi layar presentasi dan papan tulis.'],
            ['code' => 'MC-02', 'name' => 'Meeting Corner VIP', 'capacity' => 16, 'area' => 'meeting_corner', 'status' => 'available', 'notes' => 'Ruang privat berpartisi kaca untuk workshop dan rapat.'],
        ];

        foreach ($tables as $table) {
            CafeTable::updateOrCreate(['code' => $table['code']], $table);
        }

        $rules = [
            [
                'key' => 'plafon_po_idr',
                'label' => 'Plafon Maksimal PO per Pengajuan (IDR)',
                'value' => ['amount' => 15000000],
                'value_type' => 'integer',
                'description' => 'Batas nilai Purchase Order per pengajuan yang diperbolehkan oleh guardrail.',
            ],
            [
                'key' => 'auto_restock_po_plafon_idr',
                'label' => 'Referensi Nominal PO Stok Prioritas (IDR)',
                'value' => ['amount' => 2500000],
                'value_type' => 'integer',
                'description' => 'Ambang referensi klasifikasi PO stok. Seluruh PO tetap wajib ACC Pemilik sebelum Agentic AI mengirim email ke supplier.',
            ],
            [
                'key' => 'min_promo_margin_pct',
                'label' => 'Margin Minimum Promo & Bundling (%)',
                'value' => ['percentage' => 35.0],
                'value_type' => 'decimal',
                'description' => 'Bundling atau promo dengan estimasi margin di bawah angka ini ditolak otomatis oleh guardrail.',
            ],
            [
                'key' => 'max_auto_party_size',
                'label' => 'Batas Maksimal Booking Otomatis (Orang)',
                'value' => ['guests' => 6],
                'value_type' => 'integer',
                'description' => 'Booking hingga batas ini langsung terkunci otomatis; di atas batas masuk tinjauan Manager.',
            ],
            [
                'key' => 'default_lead_time_days',
                'label' => 'Lead Time Pemasok Default (Hari)',
                'value' => ['days' => 2],
                'value_type' => 'integer',
                'description' => 'Masa tunggu pengiriman standar untuk kalkulasi Dynamic Reorder Point (ROP).',
            ],
            [
                'key' => 'supplier_sla_hours',
                'label' => 'Batas SLA Konfirmasi Mitra Pemasok (Jam)',
                'value' => ['hours' => 6],
                'value_type' => 'integer',
                'description' => 'Jika mitra utama tidak merespons melewati durasi ini, AI memberi tahu Pemilik dan menyiapkan mitra cadangan.',
            ],
        ];

        foreach ($rules as $rule) {
            BusinessRule::updateOrCreate(['key' => $rule['key']], $rule);
        }
    }
}
