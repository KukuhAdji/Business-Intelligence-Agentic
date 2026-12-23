<?php

namespace Database\Seeders;

use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\RecipeBom;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class InventoryAndMenuSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            [
                'code' => 'SUP-01',
                'name' => 'Koperasi Kopi Raung Jember',
                'contact_name' => 'Pak Hendro Wijaya',
                'phone' => '081234560101',
                'email' => 'order@kopiraung.id',
                'address' => 'Jl. Raya Sumberwringin, Bondowoso - Jember',
                'lead_time_days' => 2,
                'rating' => 4.85,
                'preference_notes' => 'Pemasok utama Arabika Ijen & Robusta Jember; selalu kirim roast date maksimal H-3.',
            ],
            [
                'code' => 'SUP-02',
                'name' => 'Susu Segar Nusantara Jember',
                'contact_name' => 'Ibu Sari Dewi',
                'phone' => '081234560202',
                'email' => 'distribusi@susunusantara.id',
                'address' => 'Jl. Gajah Mada No. 88, Jember',
                'lead_time_days' => 1,
                'rating' => 4.70,
                'preference_notes' => 'Pengiriman pagi pukul 06.30 WIB dengan rantai dingin terjaga.',
            ],
            [
                'code' => 'SUP-03',
                'name' => 'Toko Bahan Kue & Sirup Harmoni',
                'contact_name' => 'Koh Budi Santoso',
                'phone' => '081234560303',
                'email' => 'sales@harmonibahan.id',
                'address' => 'Jl. Sultan Agung No. 45, Jember',
                'lead_time_days' => 2,
                'rating' => 4.55,
                'preference_notes' => 'Stok sirup impor & bahan pastry lengkap; minimal order Rp 500.000 bebas ongkir.',
            ],
            [
                'code' => 'SUP-04',
                'name' => 'Kemasan Ramah Lingkungan Jatim',
                'contact_name' => 'Mbak Rina Kartika',
                'phone' => '081234560404',
                'email' => 'cs@kemasanjatim.id',
                'address' => 'Kawasan Industri Rungkut, Surabaya',
                'lead_time_days' => 4,
                'rating' => 4.40,
                'preference_notes' => 'Lead time lebih lama (4 hari) karena pengiriman antarkota; pesan lebih awal sebelum stok kritis.',
            ],
        ];

        $supplierMap = [];
        foreach ($suppliers as $data) {
            $supplier = Supplier::updateOrCreate(['code' => $data['code']], $data);
            $supplierMap[$data['code']] = $supplier->id;
        }

        $ingredients = [
            ['sku' => 'ING-ARB-01', 'name' => 'Biji Kopi Arabika Ijen', 'unit' => 'gram', 'current_stock' => 14500, 'reorder_point' => 6000, 'unit_cost_idr' => 240, 'shelf_life_days' => 180, 'category' => 'non_perishable', 'supplier' => 'SUP-01'],
            ['sku' => 'ING-RBS-02', 'name' => 'Biji Kopi Robusta Jember', 'unit' => 'gram', 'current_stock' => 9200, 'reorder_point' => 4000, 'unit_cost_idr' => 150, 'shelf_life_days' => 180, 'category' => 'non_perishable', 'supplier' => 'SUP-01'],
            ['sku' => 'ING-MLK-03', 'name' => 'Susu Segar Pasteurisasi', 'unit' => 'ml', 'current_stock' => 11500, 'reorder_point' => 15000, 'unit_cost_idr' => 22, 'shelf_life_days' => 5, 'category' => 'perishable', 'supplier' => 'SUP-02'],
            ['sku' => 'ING-OAT-04', 'name' => 'Susu Oat Barista', 'unit' => 'ml', 'current_stock' => 8400, 'reorder_point' => 5000, 'unit_cost_idr' => 42, 'shelf_life_days' => 30, 'category' => 'perishable', 'supplier' => 'SUP-02'],
            ['sku' => 'ING-ARN-05', 'name' => 'Gula Aren Cair', 'unit' => 'ml', 'current_stock' => 7500, 'reorder_point' => 3000, 'unit_cost_idr' => 35, 'shelf_life_days' => 90, 'category' => 'non_perishable', 'supplier' => 'SUP-03'],
            ['sku' => 'ING-HZL-06', 'name' => 'Sirup Hazelnut', 'unit' => 'ml', 'current_stock' => 4200, 'reorder_point' => 2000, 'unit_cost_idr' => 110, 'shelf_life_days' => 180, 'category' => 'non_perishable', 'supplier' => 'SUP-03'],
            ['sku' => 'ING-VNL-07', 'name' => 'Sirup Vanila Racikan', 'unit' => 'ml', 'current_stock' => 1800, 'reorder_point' => 2200, 'unit_cost_idr' => 85, 'shelf_life_days' => 14, 'category' => 'perishable', 'supplier' => 'SUP-03'],
            ['sku' => 'ING-MTC-08', 'name' => 'Bubuk Matcha Uji', 'unit' => 'gram', 'current_stock' => 1600, 'reorder_point' => 700, 'unit_cost_idr' => 420, 'shelf_life_days' => 120, 'category' => 'non_perishable', 'supplier' => 'SUP-03'],
            ['sku' => 'ING-CHC-09', 'name' => 'Bubuk Cokelat Premium', 'unit' => 'gram', 'current_stock' => 3200, 'reorder_point' => 1200, 'unit_cost_idr' => 180, 'shelf_life_days' => 150, 'category' => 'non_perishable', 'supplier' => 'SUP-03'],
            ['sku' => 'ING-MNG-10', 'name' => 'Puree Mangga Segar', 'unit' => 'ml', 'current_stock' => 2800, 'reorder_point' => 2500, 'unit_cost_idr' => 48, 'shelf_life_days' => 4, 'category' => 'perishable', 'supplier' => 'SUP-02'],
            ['sku' => 'ING-LMN-11', 'name' => 'Lemon Segar', 'unit' => 'gram', 'current_stock' => 3500, 'reorder_point' => 1500, 'unit_cost_idr' => 30, 'shelf_life_days' => 7, 'category' => 'perishable', 'supplier' => 'SUP-02'],
            ['sku' => 'ING-MNT-12', 'name' => 'Daun Mint Segar', 'unit' => 'gram', 'current_stock' => 450, 'reorder_point' => 300, 'unit_cost_idr' => 60, 'shelf_life_days' => 4, 'category' => 'perishable', 'supplier' => 'SUP-02'],
            ['sku' => 'ING-CRS-13', 'name' => 'Butter Croissant Frozen', 'unit' => 'pcs', 'current_stock' => 38, 'reorder_point' => 25, 'unit_cost_idr' => 8500, 'shelf_life_days' => 14, 'category' => 'perishable', 'supplier' => 'SUP-03'],
            ['sku' => 'ING-BRW-14', 'name' => 'Brownies Panggang', 'unit' => 'pcs', 'current_stock' => 24, 'reorder_point' => 15, 'unit_cost_idr' => 7200, 'shelf_life_days' => 5, 'category' => 'perishable', 'supplier' => 'SUP-03'],
            ['sku' => 'ING-CUP-15', 'name' => 'Cup Plastik 16oz + Lid', 'unit' => 'pcs', 'current_stock' => 650, 'reorder_point' => 400, 'unit_cost_idr' => 950, 'shelf_life_days' => null, 'category' => 'non_perishable', 'supplier' => 'SUP-04'],
            ['sku' => 'ING-ICE-16', 'name' => 'Es Batu Kristal', 'unit' => 'gram', 'current_stock' => 25000, 'reorder_point' => 15000, 'unit_cost_idr' => 3, 'shelf_life_days' => 2, 'category' => 'perishable', 'supplier' => 'SUP-02'],
        ];

        $ingredientMap = [];
        foreach ($ingredients as $item) {
            $supplierId = $supplierMap[$item['supplier']];
            unset($item['supplier']);
            $item['preferred_supplier_id'] = $supplierId;
            $ing = Ingredient::updateOrCreate(['sku' => $item['sku']], $item);
            $ingredientMap[$item['sku']] = $ing;
        }

        $menus = [
            ['sku' => 'MNU-01', 'name' => 'Es Kopi Susu BRISE', 'category' => 'coffee', 'price_idr' => 24000, 'description' => 'Signature espresso house blend dengan susu segar dan gula aren lokal.', 'bom' => [['ING-ARB-01', 12], ['ING-RBS-02', 6], ['ING-MLK-03', 140], ['ING-ARN-05', 25], ['ING-ICE-16', 120], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-02', 'name' => 'Americano Ijen', 'category' => 'coffee', 'price_idr' => 20000, 'description' => 'Double shot Arabika Ijen dengan karakter fruity bersih.', 'bom' => [['ING-ARB-01', 18], ['ING-ICE-16', 100], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-03', 'name' => 'Cappuccino Hangat', 'category' => 'coffee', 'price_idr' => 26000, 'description' => 'Espresso seimbang dengan microfoam susu segar lembut.', 'bom' => [['ING-ARB-01', 18], ['ING-MLK-03', 150]]],
            ['sku' => 'MNU-04', 'name' => 'Hazelnut Latte', 'category' => 'coffee', 'price_idr' => 29000, 'description' => 'Latte klasik dengan aroma kacang hazelnut panggang.', 'bom' => [['ING-ARB-01', 18], ['ING-MLK-03', 150], ['ING-HZL-06', 20], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-05', 'name' => 'Vanilla Oat Latte', 'category' => 'coffee', 'price_idr' => 32000, 'description' => 'Espresso Ijen dipadukan susu oat creamy dan sirup vanila racikan.', 'bom' => [['ING-ARB-01', 18], ['ING-OAT-04', 160], ['ING-VNL-07', 20], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-06', 'name' => 'Aren Macchiato', 'category' => 'coffee', 'price_idr' => 28000, 'description' => 'Espresso layered dengan foam susu dan saus gula aren.', 'bom' => [['ING-ARB-01', 12], ['ING-RBS-02', 6], ['ING-MLK-03', 150], ['ING-ARN-05', 20], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-07', 'name' => 'V60 Manual Brew Ijen', 'category' => 'coffee', 'price_idr' => 27000, 'description' => 'Seduh manual pour-over single origin Ijen.', 'bom' => [['ING-ARB-01', 16]]],
            ['sku' => 'MNU-08', 'name' => 'Matcha Latte', 'category' => 'non_coffee', 'price_idr' => 28000, 'description' => 'Matcha Uji autentik dengan susu segar dingin/hangat.', 'bom' => [['ING-MTC-08', 8], ['ING-MLK-03', 170], ['ING-ICE-16', 100], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-09', 'name' => 'Signature Dark Chocolate', 'category' => 'non_coffee', 'price_idr' => 27000, 'description' => 'Cokelat hitam pekat berpadu susu segar.', 'bom' => [['ING-CHC-09', 22], ['ING-MLK-03', 170], ['ING-ICE-16', 100], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-10', 'name' => 'Mango Breeze', 'category' => 'non_coffee', 'price_idr' => 25000, 'description' => 'Minuman segar puree mangga asli dengan sentuhan lemon.', 'bom' => [['ING-MNG-10', 60], ['ING-LMN-11', 15], ['ING-ICE-16', 130], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-11', 'name' => 'Lemon Mint Sparkle', 'category' => 'non_coffee', 'price_idr' => 23000, 'description' => 'Perasan lemon segar dengan daun mint dan es kristal.', 'bom' => [['ING-LMN-11', 30], ['ING-MNT-12', 4], ['ING-ARN-05', 15], ['ING-ICE-16', 130], ['ING-CUP-15', 1]]],
            ['sku' => 'MNU-12', 'name' => 'Butter Croissant', 'category' => 'pastry', 'price_idr' => 22000, 'description' => 'Croissant panggang hangat berlapis mentega renyah.', 'bom' => [['ING-CRS-13', 1]]],
            ['sku' => 'MNU-13', 'name' => 'Fudge Brownies', 'category' => 'pastry', 'price_idr' => 20000, 'description' => 'Brownies cokelat lembut dengan crust renyah.', 'bom' => [['ING-BRW-14', 1]]],
            ['sku' => 'MNU-14', 'name' => 'Paket Meeting Coffee Break', 'category' => 'food', 'price_idr' => 45000, 'description' => 'Bundling Americano/Cappuccino + Butter Croissant untuk tamu meeting.', 'bom' => [['ING-ARB-01', 18], ['ING-MLK-03', 100], ['ING-CRS-13', 1], ['ING-CUP-15', 1]]],
        ];

        foreach ($menus as $menuData) {
            $bomItems = $menuData['bom'];
            unset($menuData['bom']);

            $cogs = 0;
            foreach ($bomItems as [$ingSku, $qty]) {
                $cogs += (int) round($ingredientMap[$ingSku]->unit_cost_idr * $qty);
            }
            $marginPct = $menuData['price_idr'] > 0
                ? round((($menuData['price_idr'] - $cogs) / $menuData['price_idr']) * 100, 2)
                : 0;

            $menu = MenuItem::updateOrCreate(
                ['sku' => $menuData['sku']],
                array_merge($menuData, [
                    'cogs_idr' => $cogs,
                    'margin_pct' => $marginPct,
                    'is_available' => true,
                ])
            );

            foreach ($bomItems as [$ingSku, $qty]) {
                $ing = $ingredientMap[$ingSku];
                RecipeBom::updateOrCreate(
                    ['menu_item_id' => $menu->id, 'ingredient_id' => $ing->id],
                    ['quantity_required' => $qty, 'unit' => $ing->unit]
                );
            }
        }
    }
}
