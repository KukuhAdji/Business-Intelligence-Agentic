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

        // Seed 90 days of historical sales on core BOM-linked menus so N-HiTS 30d has a 90d lookback window.
        $menus = MenuItem::with('recipeBoms')
            ->whereIn('sku', [
                'MNU-01', 'MNU-02', 'MNU-03', 'MNU-04', 'MNU-05', 'MNU-06', 'MNU-07',
                'MNU-08', 'MNU-09', 'MNU-10', 'MNU-11', 'MNU-12', 'MNU-13', 'MNU-14',
            ])
            ->orderBy('sku')
            ->get();

        if ($menus->isEmpty()) {
            return;
        }

        $ingredients = Ingredient::query()->get()->keyBy('id');
        $managerId = User::where('role', User::ROLE_MANAGER)->value('id');
        $paymentMethods = ['qris', 'qris', 'qris', 'cash', 'debit', 'transfer'];

        $salesBatch = [];
        $movementBatch = [];
        $stockTracker = $ingredients->mapWithKeys(fn ($ing) => [$ing->id => (float) $ing->current_stock])->toArray();

        $days = 90;
        $now = now()->startOfDay();
        $txCounter = 1;

        for ($d = $days; $d >= 1; $d--) {
            $date = $now->copy()->subDays($d);
            $dayOfMonth = (int) $date->day;
            $isWeekend = $date->isFriday() || $date->isSaturday() || $date->isSunday();
            $isPayday = $dayOfMonth >= 25 || $dayOfMonth <= 5;
            $isMidMonthDip = $dayOfMonth >= 16 && $dayOfMonth <= 22;

            $baseTx = $isWeekend ? 44 : 28;
            if ($isPayday) {
                $baseTx = (int) round($baseTx * 1.14);
            } elseif ($isMidMonthDip) {
                $baseTx = (int) round($baseTx * 0.91);
            }
            $txCountForDay = $baseTx + (($d * 3) % 7);

            $dailyIngredientUsage = [];

            for ($i = 0; $i < $txCountForDay; $i++) {
                $menuIdx = ($i + $d) % $menus->count();
                if ($i % 3 === 0) {
                    $menuIdx = $i % 5;
                }
                $menu = $menus[$menuIdx];
                $qty = ($isWeekend && $i % 4 === 0) ? 2 : 1;
                $total = $menu->price_idr * $qty;
                $hour = 8 + (($i * 7) % 14);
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
                    'recorded_by' => $managerId,
                    'created_at' => $soldAt,
                    'updated_at' => $soldAt,
                ];

                foreach ($menu->recipeBoms as $bom) {
                    $deduct = (float) $bom->quantity_required * $qty;
                    $dailyIngredientUsage[$bom->ingredient_id] = ($dailyIngredientUsage[$bom->ingredient_id] ?? 0.0) + $deduct;
                }
            }

            foreach ($dailyIngredientUsage as $ingredientId => $usedQty) {
                $ing = $ingredients->get($ingredientId);
                if (! $ing) {
                    continue;
                }
                $movementBatch[] = [
                    'ingredient_id' => $ingredientId,
                    'movement_type' => 'sale_deduction',
                    'quantity_delta' => -round($usedQty, 3),
                    'stock_after' => max(0.0, round((float) ($stockTracker[$ingredientId] ?? 0), 3)),
                    'reference_type' => 'sales_daily',
                    'reference_id' => null,
                    'notes' => 'Akumulasi pemakaian BOM harian',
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
