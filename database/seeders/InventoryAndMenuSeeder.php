<?php

namespace Database\Seeders;

use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\RecipeBom;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class InventoryAndMenuSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            [
                'code' => 'SUP-01',
                'name' => 'Koperasi Kopi Raung Jember',
                'contact_name' => 'Pak Hendro Wijaya',
                'phone' => '6281234560101',
                'whatsapp_number' => '6281234560101',
                'email' => 'kukuhadjipramuktilaksono@gmail.com',
                'address' => 'Jl. Raya Sumberwringin, Bondowoso - Jember',
                'lead_time_days' => 2,
                'rating' => 4.85,
                'preference_notes' => 'Pemasok utama Arabika Ijen & Robusta Jember; roast date maksimal H-3.',
            ],
            [
                'code' => 'SUP-02',
                'name' => 'Susu Segar Nusantara Jember',
                'contact_name' => 'Ibu Sari Dewi',
                'phone' => '6281234560202',
                'whatsapp_number' => '6281234560202',
                'email' => 'kukuhadjipramuktilaksono@gmail.com',
                'address' => 'Jl. Gajah Mada No. 88, Jember',
                'lead_time_days' => 1,
                'rating' => 4.70,
                'preference_notes' => 'Pengiriman rantai dingin pukul 06.30 WIB sebelum jam buka gerai.',
            ],
            [
                'code' => 'SUP-03',
                'name' => 'Toko Bahan Kue & Sirup Harmoni',
                'contact_name' => 'Koh Budi Santoso',
                'phone' => '6281234560303',
                'whatsapp_number' => '6281234560303',
                'email' => 'kukuhadjipramuktilaksono@gmail.com',
                'address' => 'Jl. Sultan Agung No. 45, Jember',
                'lead_time_days' => 2,
                'rating' => 4.55,
                'preference_notes' => 'Pemasok sirup, bubuk minuman, dan bahan pastry; minimal order Rp 500.000 bebas ongkir.',
            ],
            [
                'code' => 'SUP-04',
                'name' => 'Kemasan Ramah Lingkungan Jatim',
                'contact_name' => 'Mbak Rina Kartika',
                'phone' => '6281234560404',
                'whatsapp_number' => '6281234560404',
                'email' => 'kukuhadjipramuktilaksono@gmail.com',
                'address' => 'Kawasan Industri Rungkut, Surabaya',
                'lead_time_days' => 4,
                'rating' => 4.40,
                'preference_notes' => 'Pengiriman antarkota 4 hari; pesan lebih awal sebelum menyentuh ROP.',
            ],
        ];

        $supplierMap = [];
        foreach ($suppliers as $data) {
            $supplier = Supplier::updateOrCreate(['code' => $data['code']], $data);
            $supplierMap[$data['code']] = $supplier->id;
        }

        $ingredients = [
            ['sku' => 'ING-ARB-01', 'name' => 'Biji Kopi Arabika Ijen', 'unit' => 'gram', 'current_stock' => 14500, 'reorder_point' => 6000, 'unit_cost_idr' => 240, 'shelf_life_days' => 180, 'category' => 'dry', 'supplier' => 'SUP-01', 'fallback' => 'SUP-03'],
            ['sku' => 'ING-RBS-02', 'name' => 'Biji Kopi Robusta Jember', 'unit' => 'gram', 'current_stock' => 9200, 'reorder_point' => 4000, 'unit_cost_idr' => 150, 'shelf_life_days' => 180, 'category' => 'dry', 'supplier' => 'SUP-01', 'fallback' => 'SUP-03'],
            ['sku' => 'ING-MLK-03', 'name' => 'Susu Segar Pasteurisasi', 'unit' => 'ml', 'current_stock' => 11500, 'reorder_point' => 15000, 'unit_cost_idr' => 22, 'shelf_life_days' => 5, 'category' => 'perishable', 'supplier' => 'SUP-02', 'fallback' => 'SUP-03'],
            ['sku' => 'ING-OAT-04', 'name' => 'Susu Oat Barista', 'unit' => 'ml', 'current_stock' => 8400, 'reorder_point' => 5000, 'unit_cost_idr' => 42, 'shelf_life_days' => 30, 'category' => 'perishable', 'supplier' => 'SUP-02', 'fallback' => 'SUP-03'],
            ['sku' => 'ING-ARN-05', 'name' => 'Gula Aren Cair', 'unit' => 'ml', 'current_stock' => 7500, 'reorder_point' => 3000, 'unit_cost_idr' => 35, 'shelf_life_days' => 90, 'category' => 'dry', 'supplier' => 'SUP-03', 'fallback' => 'SUP-01'],
            ['sku' => 'ING-HZL-06', 'name' => 'Sirup Hazelnut', 'unit' => 'ml', 'current_stock' => 4200, 'reorder_point' => 2000, 'unit_cost_idr' => 110, 'shelf_life_days' => 180, 'category' => 'dry', 'supplier' => 'SUP-03', 'fallback' => 'SUP-02'],
            ['sku' => 'ING-VNL-07', 'name' => 'Sirup Vanila Racikan', 'unit' => 'ml', 'current_stock' => 1800, 'reorder_point' => 2200, 'unit_cost_idr' => 85, 'shelf_life_days' => 14, 'category' => 'perishable', 'supplier' => 'SUP-03', 'fallback' => 'SUP-02'],
            ['sku' => 'ING-MTC-08', 'name' => 'Bubuk Matcha Uji', 'unit' => 'gram', 'current_stock' => 1600, 'reorder_point' => 700, 'unit_cost_idr' => 420, 'shelf_life_days' => 120, 'category' => 'dry', 'supplier' => 'SUP-03', 'fallback' => 'SUP-01'],
            ['sku' => 'ING-CHC-09', 'name' => 'Bubuk Cokelat Premium', 'unit' => 'gram', 'current_stock' => 3200, 'reorder_point' => 1200, 'unit_cost_idr' => 180, 'shelf_life_days' => 150, 'category' => 'dry', 'supplier' => 'SUP-03', 'fallback' => 'SUP-01'],
            ['sku' => 'ING-MNG-10', 'name' => 'Puree Mangga Segar', 'unit' => 'ml', 'current_stock' => 2800, 'reorder_point' => 2500, 'unit_cost_idr' => 48, 'shelf_life_days' => 4, 'category' => 'perishable', 'supplier' => 'SUP-02', 'fallback' => 'SUP-03'],
            ['sku' => 'ING-LMN-11', 'name' => 'Lemon Segar', 'unit' => 'gram', 'current_stock' => 3500, 'reorder_point' => 1500, 'unit_cost_idr' => 30, 'shelf_life_days' => 7, 'category' => 'perishable', 'supplier' => 'SUP-02', 'fallback' => 'SUP-03'],
            ['sku' => 'ING-MNT-12', 'name' => 'Daun Mint Segar', 'unit' => 'gram', 'current_stock' => 450, 'reorder_point' => 300, 'unit_cost_idr' => 60, 'shelf_life_days' => 4, 'category' => 'perishable', 'supplier' => 'SUP-02', 'fallback' => 'SUP-03'],
            ['sku' => 'ING-CRS-13', 'name' => 'Butter Croissant Frozen', 'unit' => 'pcs', 'current_stock' => 38, 'reorder_point' => 25, 'unit_cost_idr' => 8500, 'shelf_life_days' => 14, 'category' => 'perishable', 'supplier' => 'SUP-03', 'fallback' => 'SUP-02'],
            ['sku' => 'ING-BRW-14', 'name' => 'Brownies Panggang', 'unit' => 'pcs', 'current_stock' => 24, 'reorder_point' => 15, 'unit_cost_idr' => 7200, 'shelf_life_days' => 5, 'category' => 'perishable', 'supplier' => 'SUP-03', 'fallback' => 'SUP-02'],
            ['sku' => 'ING-CUP-15', 'name' => 'Cup Plastik 16oz + Lid', 'unit' => 'pcs', 'current_stock' => 650, 'reorder_point' => 400, 'unit_cost_idr' => 950, 'shelf_life_days' => null, 'category' => 'packaging', 'supplier' => 'SUP-04', 'fallback' => 'SUP-03'],
            ['sku' => 'ING-ICE-16', 'name' => 'Es Batu Kristal', 'unit' => 'gram', 'current_stock' => 25000, 'reorder_point' => 15000, 'unit_cost_idr' => 3, 'shelf_life_days' => 2, 'category' => 'perishable', 'supplier' => 'SUP-02', 'fallback' => 'SUP-03'],
        ];

        $ingredientMap = [];
        foreach ($ingredients as $item) {
            $supplierId = $supplierMap[$item['supplier']];
            $fallbackId = $supplierMap[$item['fallback']] ?? null;
            unset($item['supplier'], $item['fallback']);
            $item['preferred_supplier_id'] = $supplierId;
            $item['fallback_supplier_id'] = $fallbackId;
            $ing = Ingredient::updateOrCreate(['sku' => $item['sku']], $item);
            $ingredientMap[$item['sku']] = $ing;
        }

        // Core BOM-linked BRISE menus plus real storefront catalog.
        $menus = [
            // Core BOM Operational Menus (MNU-01..MNU-14)
            [
                'sku' => 'MNU-01', 'name' => 'Es Kopi Susu BRISE', 'slug' => 'es-kopi-susu-brise',
                'category' => 'coffee', 'display_category' => 'Coffee Series', 'category_slug' => 'coffee-series',
                'price_idr' => 24000, 'image_path' => 'images/portal/menu/coffee-series/butterscotch-latte-ice-hot.jpeg', 'is_featured' => true,
                'description' => 'Signature espresso house blend dengan susu segar dan gula aren lokal.',
                'taste_tags' => ['creamy', 'sweet', 'balanced', 'signature'], 'dietary_tags' => ['coffee', 'dairy'],
                'bom' => [['ING-ARB-01', 12], ['ING-RBS-02', 6], ['ING-MLK-03', 140], ['ING-ARN-05', 25], ['ING-ICE-16', 120], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-02', 'name' => 'Americano', 'slug' => 'americano',
                'category' => 'coffee', 'display_category' => 'Coffee Series', 'category_slug' => 'coffee-series',
                'price_idr' => 14000, 'image_path' => 'images/portal/menu/coffee-series/americano.jpeg', 'is_featured' => true,
                'description' => 'Double shot Arabika Ijen dengan karakter fruity bersih dan rendah kalori.',
                'taste_tags' => ['bitter', 'bold', 'clean', 'refreshing'], 'dietary_tags' => ['coffee', 'dairy_free', 'low_sugar', 'vegan'],
                'bom' => [['ING-ARB-01', 18], ['ING-ICE-16', 100], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-03', 'name' => 'Cappuccino', 'slug' => 'cappuccino',
                'category' => 'coffee', 'display_category' => 'Coffee Series', 'category_slug' => 'coffee-series',
                'price_idr' => 19000, 'image_path' => null, 'is_featured' => false,
                'description' => 'Espresso seimbang dengan microfoam susu segar lembut.',
                'taste_tags' => ['balanced', 'creamy', 'warm'], 'dietary_tags' => ['coffee', 'dairy', 'low_sugar'],
                'bom' => [['ING-ARB-01', 18], ['ING-MLK-03', 150]],
            ],
            [
                'sku' => 'MNU-04', 'name' => 'Hazelnut Latte Ice / Hot', 'slug' => 'hazelnut-latte-ice-hot',
                'category' => 'coffee', 'display_category' => 'Coffee Series', 'category_slug' => 'coffee-series',
                'price_idr' => 21000, 'image_path' => null, 'is_featured' => false,
                'description' => 'Latte klasik dengan aroma kacang hazelnut panggang yang lembut.',
                'taste_tags' => ['nutty', 'creamy', 'sweet'], 'dietary_tags' => ['coffee', 'dairy'],
                'bom' => [['ING-ARB-01', 18], ['ING-MLK-03', 150], ['ING-HZL-06', 20], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-05', 'name' => 'Vanilla Oat Latte', 'slug' => 'vanilla-oat-latte',
                'category' => 'coffee', 'display_category' => 'Coffee Series', 'category_slug' => 'coffee-series',
                'price_idr' => 29000, 'image_path' => 'images/portal/menu/coffee-series/avocado-latte.jpeg', 'is_featured' => true,
                'description' => 'Espresso Ijen dipadukan susu oat creamy ramah lambung dan sirup vanila racikan.',
                'taste_tags' => ['creamy', 'sweet', 'smooth', 'gentle'], 'dietary_tags' => ['coffee', 'oat_milk', 'dairy_free', 'stomach_friendly'],
                'bom' => [['ING-ARB-01', 18], ['ING-OAT-04', 160], ['ING-VNL-07', 20], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-06', 'name' => 'Brown Sugar Latte', 'slug' => 'brown-sugar-latte',
                'category' => 'coffee', 'display_category' => 'Coffee Series', 'category_slug' => 'coffee-series',
                'price_idr' => 21000, 'image_path' => null, 'is_featured' => false,
                'description' => 'Espresso berlapis foam susu dan saus gula aren karamel.',
                'taste_tags' => ['sweet', 'creamy', 'caramel'], 'dietary_tags' => ['coffee', 'dairy'],
                'bom' => [['ING-ARB-01', 12], ['ING-RBS-02', 6], ['ING-MLK-03', 150], ['ING-ARN-05', 20], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-07', 'name' => 'V60 Manual Brew Ijen', 'slug' => 'v60-manual-brew-ijen',
                'category' => 'coffee', 'display_category' => 'Coffee Series', 'category_slug' => 'coffee-series',
                'price_idr' => 25000, 'image_path' => null, 'is_featured' => false,
                'description' => 'Seduh manual pour-over single origin Ijen dengan aroma floral bersih.',
                'taste_tags' => ['fruity', 'floral', 'clean', 'bitter'], 'dietary_tags' => ['coffee', 'dairy_free', 'low_sugar', 'vegan'],
                'bom' => [['ING-ARB-01', 16]],
            ],
            [
                'sku' => 'MNU-08', 'name' => 'Milky Matcha', 'slug' => 'milky-matcha',
                'category' => 'non_coffee', 'display_category' => 'Milky Series', 'category_slug' => 'milky-series',
                'price_idr' => 17000, 'image_path' => 'images/portal/menu/milky-series/milky-matcha.jpeg', 'is_featured' => true,
                'description' => 'Matcha Uji autentik dipadukan susu segar lembut, cocok untuk fokus tanpa kopi.',
                'taste_tags' => ['creamy', 'earthy', 'sweet', 'smooth'], 'dietary_tags' => ['non_coffee', 'dairy', 'stomach_friendly'],
                'bom' => [['ING-MTC-08', 8], ['ING-MLK-03', 170], ['ING-ICE-16', 100], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-09', 'name' => 'Signature Dark Chocolate', 'slug' => 'signature-dark-chocolate',
                'category' => 'non_coffee', 'display_category' => 'Milky Series', 'category_slug' => 'milky-series',
                'price_idr' => 24000, 'image_path' => null, 'is_featured' => false,
                'description' => 'Cokelat hitam pekat berpadu susu segar hangat maupun dingin.',
                'taste_tags' => ['chocolate', 'rich', 'creamy', 'sweet'], 'dietary_tags' => ['non_coffee', 'dairy'],
                'bom' => [['ING-CHC-09', 22], ['ING-MLK-03', 170], ['ING-ICE-16', 100], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-10', 'name' => 'Mango Juice', 'slug' => 'mango-juice',
                'category' => 'non_coffee', 'display_category' => 'Juice Series', 'category_slug' => 'juice-series',
                'price_idr' => 15000, 'image_path' => null, 'is_featured' => false,
                'description' => 'Minuman buah mangga segar dingin, ringan untuk siang panas di Jember.',
                'taste_tags' => ['fruity', 'fresh', 'refreshing', 'sweet'], 'dietary_tags' => ['non_coffee', 'dairy_free', 'vegan'],
                'bom' => [['ING-MNG-10', 60], ['ING-LMN-11', 15], ['ING-ICE-16', 130], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-11', 'name' => 'Orange Juice', 'slug' => 'orange-juice',
                'category' => 'non_coffee', 'display_category' => 'Juice Series', 'category_slug' => 'juice-series',
                'price_idr' => 15000, 'image_path' => 'images/portal/menu/juice-series/orange-juice.jpeg', 'is_featured' => true,
                'description' => 'Perasan jeruk segar dingin dengan keseimbangan manis dan asam menyegarkan.',
                'taste_tags' => ['fruity', 'citrus', 'refreshing', 'fresh'], 'dietary_tags' => ['non_coffee', 'dairy_free', 'vegan', 'low_sugar'],
                'bom' => [['ING-LMN-11', 30], ['ING-MNT-12', 4], ['ING-ARN-05', 15], ['ING-ICE-16', 130], ['ING-CUP-15', 1]],
            ],
            [
                'sku' => 'MNU-12', 'name' => 'Almond Croissant', 'slug' => 'almond-croissant',
                'category' => 'pastry', 'display_category' => 'Pastry & Cake', 'category_slug' => 'pastry-cake',
                'price_idr' => 24000, 'image_path' => 'images/portal/menu/pastry-cake/almond-croissant.jpeg', 'is_featured' => true,
                'description' => 'Croissant mentega renyah berlapis krim almon panggang hangat.',
                'taste_tags' => ['buttery', 'nutty', 'flaky', 'sweet'], 'dietary_tags' => ['pastry', 'snack'],
                'bom' => [['ING-CRS-13', 1]],
            ],
            [
                'sku' => 'MNU-13', 'name' => 'Brownies Cheese Cake', 'slug' => 'brownies-cheese-cake',
                'category' => 'pastry', 'display_category' => 'Cake Series', 'category_slug' => 'cake-series',
                'price_idr' => 25000, 'image_path' => 'images/portal/menu/cake-series/brownies-cheese-cake.jpeg', 'is_featured' => true,
                'description' => 'Perpaduan fudge brownies cokelat pekat dan lapisan cheesecake lembut.',
                'taste_tags' => ['chocolate', 'creamy', 'sweet', 'rich'], 'dietary_tags' => ['cake', 'pastry', 'snack'],
                'bom' => [['ING-BRW-14', 1]],
            ],
            [
                'sku' => 'MNU-14', 'name' => 'Mix Platter', 'slug' => 'mix-platter',
                'category' => 'food', 'display_category' => 'Snacks', 'category_slug' => 'snacks',
                'price_idr' => 25000, 'image_path' => 'images/portal/menu/snacks/mix-platter.jpeg', 'is_featured' => true,
                'description' => 'Camilan gurih berbagi untuk nongkrong atau rapat tim bersama kentang dan saus.',
                'taste_tags' => ['savory', 'crispy', 'sharing'], 'dietary_tags' => ['food', 'snack', 'dairy_free'],
                'bom' => [['ING-CRS-13', 1], ['ING-CUP-15', 1]],
            ],
        ];

        // Additional real BRISE storefront items.
        $additionalStorefront = [
            ['MNU-15', 'Avocado Latte', 'coffee', 'Coffee Series', 'coffee-series', 21000, 'images/portal/menu/coffee-series/avocado-latte.jpeg', true, 'Perpaduan alpukat lembut dan espresso house blend dingin.', ['creamy', 'sweet', 'rich'], ['coffee', 'dairy'], [['ING-ARB-01', 12], ['ING-MLK-03', 120], ['ING-CUP-15', 1]]],
            ['MNU-16', 'Butterscotch Latte Ice / Hot', 'coffee', 'Coffee Series', 'coffee-series', 21000, 'images/portal/menu/coffee-series/butterscotch-latte-ice-hot.jpeg', true, 'Latte lembut dengan saus butterscotch karamel gurih manis.', ['creamy', 'sweet', 'caramel'], ['coffee', 'dairy'], [['ING-ARB-01', 15], ['ING-MLK-03', 140], ['ING-ARN-05', 20], ['ING-CUP-15', 1]]],
            ['MNU-17', 'Caffe Latte', 'coffee', 'Coffee Series', 'coffee-series', 19000, null, false, 'Espresso halus dengan dominasi susu steamed yang ringan.', ['creamy', 'smooth', 'mild'], ['coffee', 'dairy', 'stomach_friendly'], [['ING-ARB-01', 15], ['ING-MLK-03', 160], ['ING-CUP-15', 1]]],
            ['MNU-18', 'Caramel Latte', 'coffee', 'Coffee Series', 'coffee-series', 21000, null, false, 'Latte susu segar beraroma karamel manis seimbang.', ['sweet', 'creamy', 'caramel'], ['coffee', 'dairy'], [['ING-ARB-01', 15], ['ING-MLK-03', 140], ['ING-ARN-05', 20], ['ING-CUP-15', 1]]],
            ['MNU-19', 'Coconut Latte Ice / Hot', 'coffee', 'Coffee Series', 'coffee-series', 20000, null, false, 'Kopi susu dengan sentuhan gurih kelapa tropis.', ['creamy', 'tropical', 'smooth'], ['coffee', 'dairy_free', 'stomach_friendly'], [['ING-ARB-01', 15], ['ING-OAT-04', 140], ['ING-CUP-15', 1]]],
            ['MNU-20', 'Coffee Tubruk', 'coffee', 'Coffee Series', 'coffee-series', 13000, null, false, 'Seduhan kopi hitam tradisional beraroma kuat khas Jember.', ['bold', 'bitter', 'warm'], ['coffee', 'dairy_free', 'low_sugar', 'vegan'], [['ING-RBS-02', 14]]],
            ['MNU-21', 'Pistachio Latte', 'coffee', 'Coffee Series', 'coffee-series', 23000, null, false, 'Latte premium dengan pasta pistachio lembut dan sedikit gurih.', ['nutty', 'creamy', 'smooth'], ['coffee', 'dairy'], [['ING-ARB-01', 15], ['ING-MLK-03', 140], ['ING-HZL-06', 15], ['ING-CUP-15', 1]]],
            ['MNU-22', 'Tiramisu Latte', 'coffee', 'Coffee Series', 'coffee-series', 21000, null, false, 'Kopi susu bercita rasa dessert tiramisu lembut.', ['sweet', 'creamy', 'dessert'], ['coffee', 'dairy'], [['ING-ARB-01', 15], ['ING-MLK-03', 140], ['ING-VNL-07', 15], ['ING-CUP-15', 1]]],
            ['MNU-23', 'Milky Matcha Berry', 'non_coffee', 'Milky Series', 'milky-series', 21000, null, false, 'Matcha creamy berlapis saus stroberi segar.', ['fruity', 'creamy', 'sweet'], ['non_coffee', 'dairy'], [['ING-MTC-08', 8], ['ING-MLK-03', 150], ['ING-CUP-15', 1]]],
            ['MNU-24', 'Milky Red Velvet', 'non_coffee', 'Milky Series', 'milky-series', 17000, 'images/portal/menu/milky-series/milky-red-velvet.jpeg', true, 'Minuman susu red velvet manis lembut tanpa kafein kopi.', ['sweet', 'creamy', 'velvety'], ['non_coffee', 'dairy', 'stomach_friendly'], [['ING-CHC-09', 15], ['ING-MLK-03', 160], ['ING-CUP-15', 1]]],
            ['MNU-25', 'Milky Taro', 'non_coffee', 'Milky Series', 'milky-series', 17000, 'images/portal/menu/milky-series/milky-taro.jpeg', true, 'Minuman taro lembut beraroma wangi dan ramah lambung.', ['sweet', 'creamy', 'mild'], ['non_coffee', 'dairy', 'stomach_friendly'], [['ING-MLK-03', 160], ['ING-VNL-07', 15], ['ING-CUP-15', 1]]],
            ['MNU-26', 'Thai Tea', 'non_coffee', 'Tea Series', 'tea-series', 15000, 'images/portal/menu/tea-series/thai-tea.jpeg', true, 'Teh Thailand autentik dengan susu kental manis segar.', ['sweet', 'creamy', 'aromatic'], ['non_coffee', 'tea', 'dairy'], [['ING-MLK-03', 100], ['ING-ICE-16', 120], ['ING-CUP-15', 1]]],
            ['MNU-27', 'Lychee Tea', 'non_coffee', 'Tea Series', 'tea-series', 16000, null, false, 'Es teh dingin dengan buah leci manis menyegarkan.', ['fruity', 'refreshing', 'sweet'], ['non_coffee', 'tea', 'dairy_free', 'vegan'], [['ING-ICE-16', 120], ['ING-ARN-05', 15], ['ING-CUP-15', 1]]],
            ['MNU-28', 'Original Tea', 'non_coffee', 'Tea Series', 'tea-series', 10000, null, false, 'Teh seduh klasik ringan, tersedia dingin atau hangat.', ['light', 'refreshing', 'clean'], ['non_coffee', 'tea', 'dairy_free', 'low_sugar', 'vegan'], [['ING-ICE-16', 100], ['ING-CUP-15', 1]]],
            ['MNU-29', 'Avocado Juice', 'non_coffee', 'Juice Series', 'juice-series', 15000, null, false, 'Jus alpukat kental segar mengenyangkan.', ['creamy', 'fresh', 'sweet'], ['non_coffee', 'dairy_free', 'stomach_friendly'], [['ING-ICE-16', 100], ['ING-CUP-15', 1]]],
            ['MNU-30', 'Guava Juice', 'non_coffee', 'Juice Series', 'juice-series', 15000, null, false, 'Jus jambu merah segar kaya vitamin C.', ['fruity', 'refreshing', 'fresh'], ['non_coffee', 'dairy_free', 'vegan'], [['ING-ICE-16', 100], ['ING-CUP-15', 1]]],
            ['MNU-31', 'Watermelon Juice', 'non_coffee', 'Juice Series', 'juice-series', 15000, null, false, 'Jus semangka dingin menyegarkan untuk cuaca panas.', ['fruity', 'refreshing', 'light'], ['non_coffee', 'dairy_free', 'low_sugar', 'vegan'], [['ING-ICE-16', 100], ['ING-CUP-15', 1]]],
            ['MNU-32', 'Mineral Water', 'non_coffee', 'Juice Series', 'juice-series', 5000, null, false, 'Air mineral botol dingin.', ['clean', 'light'], ['non_coffee', 'dairy_free', 'low_sugar', 'vegan'], []],
            ['MNU-33', 'Butter Croissant', 'pastry', 'Pastry & Cake', 'pastry-cake', 15000, null, false, 'Croissant panggang hangat berlapis mentega renyah.', ['buttery', 'flaky', 'warm'], ['pastry', 'snack'], [['ING-CRS-13', 1]]],
            ['MNU-34', 'Caramel Croissant', 'pastry', 'Pastry & Cake', 'pastry-cake', 30000, 'images/portal/menu/pastry-cake/caramel-croissant.jpeg', true, 'Croissant lapis saus karamel lembut dan taburan gurih.', ['sweet', 'caramel', 'flaky'], ['pastry', 'snack'], [['ING-CRS-13', 1]]],
            ['MNU-35', 'Cream & Cookies Croissant', 'pastry', 'Pastry & Cake', 'pastry-cake', 22000, 'images/portal/menu/pastry-cake/cream-cookies-croissant.jpeg', true, 'Croissant dengan isian krim vanila dan remah cookies renyah.', ['creamy', 'sweet', 'crunchy'], ['pastry', 'snack'], [['ING-CRS-13', 1]]],
            ['MNU-36', 'Floss Fire Saltbread', 'pastry', 'Pastry & Cake', 'pastry-cake', 15000, 'images/portal/menu/pastry-cake/floss-fire-saltbread.jpeg', true, 'Roti asin mentega lembut bertabur abon pedas gurih.', ['savory', 'spicy', 'buttery'], ['pastry', 'snack'], []],
            ['MNU-37', 'Chocolate Croissant', 'pastry', 'Pastry & Cake', 'pastry-cake', 22000, null, false, 'Croissant renyah dengan isian batang cokelat gelap.', ['chocolate', 'buttery', 'sweet'], ['pastry', 'snack'], [['ING-CRS-13', 1]]],
            ['MNU-38', 'Cheesy Patty Saltbread', 'pastry', 'Pastry & Cake', 'pastry-cake', 18000, null, false, 'Saltbread gurih dengan isian patty daging dan keju leleh.', ['savory', 'cheesy', 'filling'], ['pastry', 'food', 'snack'], []],
            ['MNU-39', 'Choco Pistachio Kunafa Saltbread', 'pastry', 'Pastry & Cake', 'pastry-cake', 20000, null, false, 'Saltbread dengan isian pistachio kunafa renyah dan cokelat.', ['nutty', 'sweet', 'crunchy'], ['pastry', 'snack'], []],
            ['MNU-40', 'Tiramisu Almond Donat', 'pastry', 'Donuts Series', 'donuts-series', 16000, 'images/portal/menu/donuts-series/tiramisu-almond-donat.jpeg', true, 'Donat empuk berlapis glaze tiramisu dan irisan almon panggang.', ['sweet', 'nutty', 'soft'], ['pastry', 'snack'], []],
            ['MNU-41', 'Vanilla Berry Biscoff Donat', 'pastry', 'Donuts Series', 'donuts-series', 13000, 'images/portal/menu/donuts-series/vanilla-berry-biscoff-donat.jpeg', true, 'Donat lembut dengan krim vanila, berry segar, dan remah biscoff.', ['sweet', 'fruity', 'soft'], ['pastry', 'snack'], []],
            ['MNU-42', 'Matcha Biscoff Crunchy Donat', 'pastry', 'Donuts Series', 'donuts-series', 13000, null, false, 'Donat berlapis matcha dan remah biscoff renyah.', ['sweet', 'earthy', 'crunchy'], ['pastry', 'snack'], []],
            ['MNU-43', 'Oreo Cookies & Cream Donat', 'pastry', 'Donuts Series', 'donuts-series', 13000, null, false, 'Donat lembut dengan topping krim dan biskuit cokelat.', ['sweet', 'creamy', 'soft'], ['pastry', 'snack'], []],
            ['MNU-44', 'Burnt Cheese Cake', 'pastry', 'Cake Series', 'cake-series', 30000, null, false, 'Basque burnt cheesecake lembut dengan permukaan karamelisasi.', ['creamy', 'rich', 'sweet'], ['cake', 'pastry'], [['ING-BRW-14', 1]]],
            ['MNU-45', 'Christmas Reindeer Choux', 'pastry', 'Cake Series', 'cake-series', 15000, 'images/portal/menu/cake-series/christmas-reindeer-choux.jpeg', true, 'Kue sus renyah dengan isian krim vanila lembut.', ['creamy', 'sweet', 'light'], ['cake', 'pastry'], []],
            ['MNU-46', 'Choco Kunafa Cheese Cake', 'pastry', 'Cake Series', 'cake-series', 35000, null, false, 'Cheesecake cokelat dengan lapisan pistachio kunafa renyah.', ['chocolate', 'creamy', 'crunchy'], ['cake', 'pastry'], [['ING-BRW-14', 1]]],
            ['MNU-47', 'Chicken Wings Mayo', 'food', 'Snacks', 'snacks', 25000, 'images/portal/menu/snacks/chicken-wings-mayo.jpeg', true, 'Sayap ayam goreng renyah dengan cocolan saus mayo gurih.', ['savory', 'crispy', 'filling'], ['food', 'snack'], []],
            ['MNU-48', 'Spicy Chicken Wings', 'food', 'Snacks', 'snacks', 26000, 'images/portal/menu/snacks/spicy-chicken-wings.jpeg', true, 'Sayap ayam berbumbu pedas gurih untuk teman nongkrong.', ['savory', 'spicy', 'crispy'], ['food', 'snack', 'dairy_free'], []],
            ['MNU-49', 'Snack French Fries', 'food', 'Snacks', 'snacks', 15000, null, false, 'Kentang goreng renyah hangat untuk teman belajar dan ngobrol.', ['savory', 'crispy', 'light'], ['food', 'snack', 'dairy_free', 'vegan'], []],
            ['MNU-50', 'Snack Cireng', 'food', 'Snacks', 'snacks', 10000, null, false, 'Cireng renyah hangat dengan sambal rujak pedas manis.', ['savory', 'spicy', 'crispy'], ['food', 'snack', 'dairy_free', 'vegan'], []],
            ['MNU-51', 'Snack Nugget', 'food', 'Snacks', 'snacks', 12000, null, false, 'Nugget ayam goreng hangat praktis untuk teman kerja.', ['savory', 'crispy'], ['food', 'snack', 'dairy_free'], []],
        ];

        foreach ($additionalStorefront as $row) {
            $menus[] = [
                'sku' => $row[0],
                'name' => $row[1],
                'slug' => Str::slug($row[1]),
                'category' => $row[2],
                'display_category' => $row[3],
                'category_slug' => $row[4],
                'price_idr' => $row[5],
                'image_path' => $row[6],
                'is_featured' => $row[7],
                'description' => $row[8],
                'taste_tags' => $row[9],
                'dietary_tags' => $row[10],
                'bom' => $row[11],
            ];
        }

        foreach ($menus as $menuData) {
            $bomItems = $menuData['bom'];
            unset($menuData['bom']);

            $cogs = 0;
            foreach ($bomItems as [$ingSku, $qty]) {
                if (isset($ingredientMap[$ingSku])) {
                    $cogs += (int) round($ingredientMap[$ingSku]->unit_cost_idr * $qty);
                }
            }
            if ($cogs === 0) {
                $cogs = (int) round($menuData['price_idr'] * 0.42);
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
                if (! isset($ingredientMap[$ingSku])) {
                    continue;
                }
                $ing = $ingredientMap[$ingSku];
                RecipeBom::updateOrCreate(
                    ['menu_item_id' => $menu->id, 'ingredient_id' => $ing->id],
                    ['quantity_required' => $qty, 'unit' => $ing->unit]
                );
            }
        }
    }
}
