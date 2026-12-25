<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\SalesTransaction;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesRecordingService
{
    /**
     * Record one or more menu line items atomically and deduct recipe BOM ingredients.
     *
     * @param  array<int, array{menu_item_id: int, quantity: int, discount_idr?: int}>  $lineItems
     * @return array{transactions: array<int, SalesTransaction>, bom_deductions: array<int, array<string, mixed>>, total_idr: int}
     */
    public function recordSale(array $lineItems, string $paymentMethod, Carbon $soldAt, ?User $actor = null): array
    {
        $menuIds = collect($lineItems)->pluck('menu_item_id')->unique()->all();
        $menus = MenuItem::with('recipeBoms.ingredient')->whereIn('id', $menuIds)->get()->keyBy('id');

        $createdTransactions = [];
        $deductionSummary = [];
        $grandTotal = 0;

        DB::transaction(function () use ($lineItems, $menus, $paymentMethod, $soldAt, $actor, &$createdTransactions, &$deductionSummary, &$grandTotal): void {
            foreach ($lineItems as $line) {
                $menu = $menus->get((int) $line['menu_item_id']);
                if (! $menu) {
                    continue;
                }

                $qty = max(1, (int) $line['quantity']);
                $discount = max(0, (int) ($line['discount_idr'] ?? 0));
                $gross = $menu->price_idr * $qty;
                $totalIdr = max(0, $gross - $discount);
                $grandTotal += $totalIdr;

                $tx = SalesTransaction::create([
                    'transaction_code' => 'TRX-'.$soldAt->format('YmdHis').'-'.Str::upper(Str::random(4)),
                    'menu_item_id' => $menu->id,
                    'quantity' => $qty,
                    'unit_price_idr' => $menu->price_idr,
                    'total_idr' => $totalIdr,
                    'discount_idr' => $discount,
                    'payment_method' => $paymentMethod,
                    'sold_at' => $soldAt,
                    'recorded_by' => $actor?->id,
                ]);

                $createdTransactions[] = $tx;

                foreach ($menu->recipeBoms as $bom) {
                    /** @var Ingredient|null $ingredient */
                    $ingredient = Ingredient::whereKey($bom->ingredient_id)->lockForUpdate()->first();
                    if (! $ingredient) {
                        continue;
                    }

                    $deduct = round((float) $bom->quantity_required * $qty, 3);
                    $newStock = max(0.0, round((float) $ingredient->current_stock - $deduct, 3));
                    $ingredient->update(['current_stock' => $newStock]);

                    StockMovement::create([
                        'ingredient_id' => $ingredient->id,
                        'movement_type' => 'sale_deduction',
                        'quantity_delta' => -$deduct,
                        'stock_after' => $newStock,
                        'reference_type' => 'sales_transaction',
                        'reference_id' => $tx->id,
                        'notes' => "Pemotongan BOM otomatis: {$qty}x {$menu->name} ({$tx->transaction_code})",
                        'occurred_at' => $soldAt,
                        'created_by' => $actor?->id,
                    ]);

                    $key = $ingredient->sku;
                    if (! isset($deductionSummary[$key])) {
                        $deductionSummary[$key] = [
                            'sku' => $ingredient->sku,
                            'name' => $ingredient->name,
                            'unit' => $ingredient->unit,
                            'deducted' => 0.0,
                            'stock_after' => $newStock,
                        ];
                    }
                    $deductionSummary[$key]['deducted'] = round($deductionSummary[$key]['deducted'] + $deduct, 3);
                    $deductionSummary[$key]['stock_after'] = $newStock;
                }
            }
        });

        return [
            'transactions' => $createdTransactions,
            'bom_deductions' => array_values($deductionSummary),
            'total_idr' => $grandTotal,
        ];
    }

    /**
     * Parse an uploaded POS CSV file and validate SKUs before saving.
     *
     * Expected header: menu_sku,quantity,discount_idr,payment_method,sold_at
     *
     * @return array{valid_rows: array<int, array<string, mixed>>, error_rows: array<int, array<string, mixed>>, total_estimated_idr: int}
     */
    public function previewCsv(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages([
                'csv_file' => 'Berkas CSV tidak dapat dibaca.',
            ]);
        }

        $header = fgetcsv($handle);
        if (! is_array($header)) {
            fclose($handle);
            throw ValidationException::withMessages([
                'csv_file' => 'Berkas CSV kosong atau header tidak ditemukan.',
            ]);
        }

        $normalizedHeader = array_map(
            fn ($col): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $col))),
            $header
        );

        $menusBySku = MenuItem::query()->get()->keyBy(fn (MenuItem $m): string => strtoupper($m->sku));
        $validRows = [];
        $errorRows = [];
        $totalEstimated = 0;
        $lineNumber = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $lineNumber++;
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($normalizedHeader as $idx => $colName) {
                $assoc[$colName] = isset($row[$idx]) ? trim((string) $row[$idx]) : '';
            }

            $sku = strtoupper($assoc['menu_sku'] ?? $assoc['sku'] ?? '');
            $qty = (int) ($assoc['quantity'] ?? $assoc['qty'] ?? 0);
            $discount = max(0, (int) ($assoc['discount_idr'] ?? $assoc['discount'] ?? 0));
            $payment = strtolower($assoc['payment_method'] ?? 'qris');
            $soldAtRaw = $assoc['sold_at'] ?? '';

            $errors = [];
            $menu = $menusBySku->get($sku);
            if (! $menu) {
                $errors[] = "SKU '{$sku}' tidak ditemukan di katalog menu.";
            }
            if ($qty < 1 || $qty > 1000) {
                $errors[] = 'Kuantitas harus antara 1 sampai 1000.';
            }
            if (! in_array($payment, ['qris', 'cash', 'debit', 'transfer'], true)) {
                $payment = 'qris';
            }

            try {
                $soldAt = $soldAtRaw !== '' ? Carbon::parse($soldAtRaw, config('app.timezone')) : now();
            } catch (\Throwable) {
                $errors[] = "Format tanggal '{$soldAtRaw}' tidak valid.";
                $soldAt = now();
            }

            if ($errors !== []) {
                $errorRows[] = [
                    'line' => $lineNumber,
                    'sku' => $sku,
                    'quantity' => $qty,
                    'errors' => $errors,
                ];

                continue;
            }

            $lineTotal = max(0, ($menu->price_idr * $qty) - $discount);
            $totalEstimated += $lineTotal;

            $validRows[] = [
                'line' => $lineNumber,
                'menu_item_id' => $menu->id,
                'menu_sku' => $menu->sku,
                'menu_name' => $menu->name,
                'quantity' => $qty,
                'unit_price_idr' => $menu->price_idr,
                'discount_idr' => $discount,
                'total_idr' => $lineTotal,
                'payment_method' => $payment,
                'sold_at' => $soldAt->toDateTimeString(),
            ];
        }

        fclose($handle);

        return [
            'valid_rows' => $validRows,
            'error_rows' => $errorRows,
            'total_estimated_idr' => $totalEstimated,
        ];
    }

    /**
     * Commit validated preview rows into sales_transactions with BOM stock deductions.
     *
     * @param  array<int, array<string, mixed>>  $validRows
     * @return array{imported_count: int, total_idr: int, bom_deductions: array<int, array<string, mixed>>}
     */
    public function commitCsvRows(array $validRows, ?User $actor = null): array
    {
        $imported = 0;
        $totalIdr = 0;
        $combinedBom = [];

        foreach ($validRows as $row) {
            $result = $this->recordSale(
                lineItems: [[
                    'menu_item_id' => (int) $row['menu_item_id'],
                    'quantity' => (int) $row['quantity'],
                    'discount_idr' => (int) ($row['discount_idr'] ?? 0),
                ]],
                paymentMethod: (string) ($row['payment_method'] ?? 'qris'),
                soldAt: Carbon::parse((string) $row['sold_at'], config('app.timezone')),
                actor: $actor,
            );

            $imported += count($result['transactions']);
            $totalIdr += $result['total_idr'];

            foreach ($result['bom_deductions'] as $bom) {
                $sku = $bom['sku'];
                if (! isset($combinedBom[$sku])) {
                    $combinedBom[$sku] = $bom;
                } else {
                    $combinedBom[$sku]['deducted'] = round($combinedBom[$sku]['deducted'] + $bom['deducted'], 3);
                    $combinedBom[$sku]['stock_after'] = $bom['stock_after'];
                }
            }
        }

        return [
            'imported_count' => $imported,
            'total_idr' => $totalIdr,
            'bom_deductions' => array_values($combinedBom),
        ];
    }
}
