<?php

namespace Database\Seeders;

use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\SalesTransaction;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HistoricalSalesSeeder extends Seeder
{
    public function run(): void
    {
        if (SalesTransaction::query()->exists()) {
            return;
        }

        $menus = MenuItem::with('recipeBoms')->get();
        $ingredients = Ingredient::query()->get()->keyBy('id');
        $managerId = User::where('email', 'manager@brise.id')->value('id');

        $paymentMethods = ['qris', 'qris', 'qris', 'cash', 'debit'];
        $salesBatch = [];
        $movementBatch = [];

        // Track running stock backward/forward deterministically for realistic stock_after
        $stockTracker = $ingredients->mapWithKeys(fn ($ing) => [$ing->id => (float) $ing->current_stock])->toArray();

        $days = 75;
        $now = now()->startOfDay();
        $txCounter = 1;

        for ($d = $days; $d >= 1; $d--) {
            $date = $now->copy()->subDays($d);
            $isWeekend = $date->isFriday() || $date->isSaturday() || $date->isSunday();

            // Weekend traffic is ~1.5x busier than weekday
            $txCountForDay = $isWeekend ? (34 + ($d % 9)) : (20 + ($d % 7));

            // Restock perishable & staple items periodically (every 3 days)
            if ($d % 3 === 0) {
                foreach ($ingredients as $ing) {
                    $restockQty = $ing->category === 'perishable'
                        ? (float) ($ing->reorder_point * 1.1)
                        : (float) ($ing->reorder_point * 0.6);

                    $stockTracker[$ing->id] = ($stockTracker[$ing->id] ?? 0) + $restockQty;
                    $movementBatch[] = [
                        'ingredient_id' => $ing->id,
                        'movement_type' => 'in',
                        'quantity_delta' => round($restockQty, 3),
                        'stock_after' => round($stockTracker[$ing->id], 3),
                        'reference_type' => 'po',
                        'reference_id' => null,
                        'notes' => 'Penerimaan stok rutin pemasok',
                        'occurred_at' => $date->copy()->setTime(7, 30),
                        'created_by' => $managerId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            for ($i = 0; $i < $txCountForDay; $i++) {
                // Weighted selection: signature coffee sells more often
                $menuIdx = ($i + $d) % $menus->count();
                if ($i % 3 === 0) {
                    $menuIdx = $i % 4; // bias toward top 4 coffees
                }
                $menu = $menus[$menuIdx];

                $qty = ($isWeekend && $i % 5 === 0) ? 2 : 1;
                $total = $menu->price_idr * $qty;
                $hour = 8 + (($i * 7) % 14); // 08:00 - 21:00
                $minute = ($i * 13) % 60;
                $soldAt = $date->copy()->setTime($hour, $minute);

                $salesBatch[] = [
                    'transaction_code' => sprintf('TRX-%s-%05d', $date->format('Ymd'), $txCounter++),
                    'menu_item_id' => $menu->id,
                    'quantity' => $qty,
                    'unit_price_idr' => $menu->price_idr,
                    'total_idr' => $total,
                    'discount_idr' => 0,
                    'payment_method' => $paymentMethods[($i + $d) % count($paymentMethods)],
                    'sold_at' => $soldAt,
                    'created_at' => $soldAt,
                    'updated_at' => $soldAt,
                ];

                // Aggregate BOM deduction per day/tx
                foreach ($menu->recipeBoms as $bom) {
                    $delta = -1 * (float) $bom->quantity_required * $qty;
                    $current = max(0.0, ($stockTracker[$bom->ingredient_id] ?? 0) + $delta);
                    $stockTracker[$bom->ingredient_id] = $current;
                }
            }

            // Record daily summary stock_out per ingredient to keep stock_movements concise & fast
            foreach ($ingredients as $ing) {
                $dailyOut = $isWeekend ? 45 : 28;
                if ($ing->unit === 'pcs') {
                    $dailyOut = $isWeekend ? 14 : 8;
                } elseif ($ing->unit === 'ml') {
                    $dailyOut = $isWeekend ? 3200 : 1900;
                } elseif ($ing->unit === 'gram') {
                    $dailyOut = $isWeekend ? 650 : 380;
                }

                $movementBatch[] = [
                    'ingredient_id' => $ing->id,
                    'movement_type' => 'out',
                    'quantity_delta' => -$dailyOut,
                    'stock_after' => max(0, round((float) $ing->current_stock, 3)),
                    'reference_type' => 'sales_daily',
                    'reference_id' => null,
                    'notes' => 'Pemakaian harian berdasarkan penjualan POS',
                    'occurred_at' => $date->copy()->setTime(22, 0),
                    'created_by' => $managerId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::transaction(function () use ($salesBatch, $movementBatch): void {
            foreach (array_chunk($salesBatch, 500) as $chunk) {
                SalesTransaction::insert($chunk);
            }
            foreach (array_chunk($movementBatch, 500) as $chunk) {
                StockMovement::insert($chunk);
            }
        });
    }
}
