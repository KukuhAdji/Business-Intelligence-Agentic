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
    public const PERIOD_WEEKLY = 'weekly';

    public const PERIOD_MONTHLY = 'monthly';

    public function __construct(
        private readonly SpreadsheetSalesParser $parser,
    ) {}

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
     * Parse an uploaded POS CSV or XLSX file, validate SKUs + daily timestamps for N-HiTS readiness,
     * and check for existing duplicate transactions in the covered date window.
     *
     * Expected headers: sold_at,menu_sku,quantity,discount_idr,payment_method
     *
     * @return array<string, mixed>
     */
    public function previewSalesFile(UploadedFile $file, string $periodType = self::PERIOD_WEEKLY): array
    {
        $period = in_array($periodType, [self::PERIOD_WEEKLY, self::PERIOD_MONTHLY], true)
            ? $periodType
            : self::PERIOD_WEEKLY;

        $parsed = $this->parser->parseUploadedFile($file);
        $menusBySku = MenuItem::query()->get()->keyBy(fn (MenuItem $m): string => strtoupper($m->sku));
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        $validRows = [];
        $errorRows = [];
        $totalEstimated = 0;
        $dailyMap = [];

        foreach ($parsed['rows'] as $entry) {
            $lineNumber = (int) $entry['line'];
            $assoc = $entry['values'];

            $sku = strtoupper(trim((string) ($assoc['menu_sku'] ?? $assoc['sku'] ?? $assoc['kode_menu'] ?? '')));
            $qtyRaw = trim((string) ($assoc['quantity'] ?? $assoc['qty'] ?? $assoc['jumlah'] ?? ''));
            $qty = is_numeric($qtyRaw) ? (int) round((float) $qtyRaw) : 0;

            $discountRaw = trim((string) ($assoc['discount_idr'] ?? $assoc['discount'] ?? $assoc['diskon'] ?? '0'));
            $discount = is_numeric($discountRaw) ? max(0, (int) round((float) $discountRaw)) : 0;

            $paymentRaw = strtolower(trim((string) ($assoc['payment_method'] ?? $assoc['metode_pembayaran'] ?? $assoc['pembayaran'] ?? 'qris')));
            $payment = match ($paymentRaw) {
                'tunai', 'cash' => 'cash',
                'debit', 'kartu_debit' => 'debit',
                'transfer', 'transfer_bank', 'bank' => 'transfer',
                'qris', '' => 'qris',
                default => 'qris',
            };

            $soldAtRaw = trim((string) ($assoc['sold_at'] ?? $assoc['tanggal'] ?? $assoc['date'] ?? $assoc['waktu_transaksi'] ?? ''));

            $errors = [];
            $menu = $menusBySku->get($sku);
            if (! $menu) {
                $errors[] = "SKU '{$sku}' tidak ditemukan di katalog menu.";
            }
            if ($qty < 1 || $qty > 1000) {
                $errors[] = 'Kuantitas harus antara 1 sampai 1000.';
            }

            $soldAt = null;
            if ($soldAtRaw === '') {
                $errors[] = 'Kolom tanggal (sold_at) wajib diisi dengan tanggal harian transaksi agar pola N-HiTS akurat.';
            } else {
                $soldAt = $this->parseDateFlexible($soldAtRaw, $tz);
                if (! $soldAt) {
                    $errors[] = "Format tanggal '{$soldAtRaw}' tidak valid (gunakan YYYY-MM-DD atau YYYY-MM-DD HH:MM:SS).";
                }
            }

            if ($errors !== [] || ! $menu || ! $soldAt) {
                $errorRows[] = [
                    'line' => $lineNumber,
                    'sku' => $sku,
                    'quantity' => $qty,
                    'sold_at' => $soldAtRaw,
                    'errors' => $errors,
                ];

                continue;
            }

            $lineTotal = max(0, ($menu->price_idr * $qty) - $discount);
            $totalEstimated += $lineTotal;
            $dateKey = $soldAt->toDateString();

            if (! isset($dailyMap[$dateKey])) {
                $dailyMap[$dateKey] = [
                    'date' => $dateKey,
                    'date_label' => $soldAt->translatedFormat('D, d M Y'),
                    'rows' => 0,
                    'qty' => 0,
                    'total_idr' => 0,
                ];
            }
            $dailyMap[$dateKey]['rows']++;
            $dailyMap[$dateKey]['qty'] += $qty;
            $dailyMap[$dateKey]['total_idr'] += $lineTotal;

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
                'date_key' => $dateKey,
            ];
        }

        ksort($dailyMap);
        $dates = array_keys($dailyMap);
        $dateMin = $dates !== [] ? $dates[0] : null;
        $dateMax = $dates !== [] ? $dates[array_key_last($dates)] : null;
        $uniqueDaysCount = count($dates);
        $spanDays = ($dateMin && $dateMax)
            ? (int) Carbon::parse($dateMin, $tz)->diffInDays(Carbon::parse($dateMax, $tz)) + 1
            : 0;

        // Check existing DB transactions on the same date window to detect exact duplicates.
        $duplicateCount = 0;
        $existingOverlapCount = 0;
        if ($dateMin && $dateMax) {
            $existing = SalesTransaction::query()
                ->whereBetween('sold_at', [
                    Carbon::parse($dateMin, $tz)->startOfDay(),
                    Carbon::parse($dateMax, $tz)->endOfDay(),
                ])
                ->get(['menu_item_id', 'quantity', 'total_idr', 'payment_method', 'sold_at']);

            $existingOverlapCount = $existing->count();
            $existingCounts = [];
            foreach ($existing as $ex) {
                $sig = $this->duplicateSignature(
                    dateKey: Carbon::parse($ex->sold_at)->timezone($tz)->toDateString(),
                    menuItemId: (int) $ex->menu_item_id,
                    qty: (int) $ex->quantity,
                    totalIdr: (int) $ex->total_idr,
                    paymentMethod: (string) $ex->payment_method,
                );
                $existingCounts[$sig] = ($existingCounts[$sig] ?? 0) + 1;
            }

            foreach ($validRows as &$vr) {
                $sig = $this->duplicateSignature(
                    dateKey: (string) $vr['date_key'],
                    menuItemId: (int) $vr['menu_item_id'],
                    qty: (int) $vr['quantity'],
                    totalIdr: (int) $vr['total_idr'],
                    paymentMethod: (string) $vr['payment_method'],
                );
                if (($existingCounts[$sig] ?? 0) > 0) {
                    $vr['is_duplicate'] = true;
                    $existingCounts[$sig]--;
                    $duplicateCount++;
                } else {
                    $vr['is_duplicate'] = false;
                }
            }
            unset($vr);
        }

        // Evaluate N-HiTS daily distribution warnings based on chosen period (weekly vs monthly).
        $nhitsWarnings = [];
        $periodLabel = $period === self::PERIOD_MONTHLY ? 'Bulanan' : 'Mingguan';

        if ($validRows !== []) {
            if ($uniqueDaysCount === 1) {
                $nhitsWarnings[] = "Seluruh transaksi pada berkas ini hanya berada pada 1 tanggal ({$dateMin}). Pastikan berkas rekap {$periodLabel} berisi rincian tanggal harian (bukan total gabungan 1 hari) agar pola hari kerja/akhir pekan model N-HiTS tidak terdistorsi.";
            }

            if ($period === self::PERIOD_WEEKLY && $spanDays > 10) {
                $nhitsWarnings[] = "Rentang tanggal berkas mencakup {$spanDays} hari ({$dateMin} s/d {$dateMax}), lebih panjang dari 1 minggu. Jika ini rekap 1 bulan, ubah pilihan periode ke Bulanan.";
            }

            if ($period === self::PERIOD_MONTHLY) {
                if ($spanDays > 35) {
                    $nhitsWarnings[] = "Rentang tanggal berkas mencakup {$spanDays} hari ({$dateMin} s/d {$dateMax}), lebih dari 1 bulan kalender. Periksa kembali apakah terdapat kesalahan tahun atau tanggal.";
                } elseif ($uniqueDaysCount > 1 && $uniqueDaysCount < 7) {
                    $nhitsWarnings[] = "Rekap Bulanan hanya memuat {$uniqueDaysCount} tanggal unik. Tanggal kosong di antara rentang akan dibaca sebagai omset Rp 0 oleh N-HiTS.";
                }
            }

            if ($duplicateCount > 0) {
                $nhitsWarnings[] = "Terdeteksi {$duplicateCount} baris yang identik dengan transaksi yang sudah ada di rentang {$dateMin} s/d {$dateMax}. Biarkan opsi 'Lewati baris duplikat' aktif agar omset dan pemotongan stok BOM tidak ganda.";
            }
        }

        return [
            'file_name' => $file->getClientOriginalName(),
            'file_format' => strtoupper($parsed['format']),
            'period_type' => $period,
            'period_label' => $periodLabel,
            'valid_rows' => $validRows,
            'error_rows' => $errorRows,
            'total_estimated_idr' => $totalEstimated,
            'date_min' => $dateMin,
            'date_max' => $dateMax,
            'span_days' => $spanDays,
            'unique_days_count' => $uniqueDaysCount,
            'daily_breakdown' => array_values($dailyMap),
            'duplicate_count' => $duplicateCount,
            'existing_overlap_count' => $existingOverlapCount,
            'nhits_warnings' => $nhitsWarnings,
            'nhits_ready' => $validRows !== [] && $uniqueDaysCount >= 2,
        ];
    }

    /**
     * Backward-compatible alias for previewSalesFile.
     *
     * @return array<string, mixed>
     */
    public function previewCsv(UploadedFile $file, string $periodType = self::PERIOD_WEEKLY): array
    {
        return $this->previewSalesFile($file, $periodType);
    }

    /**
     * Commit validated CSV/XLSX preview rows atomically in a single short DB transaction
     * using bulk inserts and consolidated BOM deductions.
     *
     * @param  array<int, array<string, mixed>>  $validRows
     * @return array{imported_count: int, skipped_duplicates: int, total_idr: int, bom_deductions: array<int, array<string, mixed>>}
     */
    public function commitCsvRows(
        array $validRows,
        ?User $actor = null,
        bool $skipDuplicates = true,
        string $periodLabel = 'Mingguan',
    ): array {
        $rowsToImport = [];
        $skippedDuplicates = 0;

        foreach ($validRows as $row) {
            if ($skipDuplicates && ! empty($row['is_duplicate'])) {
                $skippedDuplicates++;

                continue;
            }
            $rowsToImport[] = $row;
        }

        if ($rowsToImport === []) {
            return [
                'imported_count' => 0,
                'skipped_duplicates' => $skippedDuplicates,
                'total_idr' => 0,
                'bom_deductions' => [],
            ];
        }

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $menuIds = collect($rowsToImport)->pluck('menu_item_id')->map(fn ($id): int => (int) $id)->unique()->all();
        $menus = MenuItem::with('recipeBoms')->whereIn('id', $menuIds)->get()->keyBy('id');

        // Precompute BOM deduction totals per ingredient outside the lock.
        $bomNeededByIngredient = [];
        $salesInsertPayloads = [];
        $totalIdr = 0;
        $nowTs = now();
        $dateKeys = [];

        foreach ($rowsToImport as $row) {
            $menuId = (int) $row['menu_item_id'];
            $menu = $menus->get($menuId);
            if (! $menu) {
                continue;
            }

            $qty = max(1, (int) $row['quantity']);
            $discount = max(0, (int) ($row['discount_idr'] ?? 0));
            $lineTotal = max(0, ($menu->price_idr * $qty) - $discount);
            $soldAt = Carbon::parse((string) $row['sold_at'], $tz);
            $dateKeys[] = $soldAt->toDateString();
            $totalIdr += $lineTotal;

            $salesInsertPayloads[] = [
                'transaction_code' => 'TRX-'.$soldAt->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'menu_item_id' => $menu->id,
                'quantity' => $qty,
                'unit_price_idr' => $menu->price_idr,
                'total_idr' => $lineTotal,
                'discount_idr' => $discount,
                'payment_method' => (string) ($row['payment_method'] ?? 'qris'),
                'sold_at' => $soldAt->toDateTimeString(),
                'recorded_by' => $actor?->id,
                'created_at' => $nowTs,
                'updated_at' => $nowTs,
            ];

            foreach ($menu->recipeBoms as $bom) {
                $ingId = (int) $bom->ingredient_id;
                $bomNeededByIngredient[$ingId] = round(
                    ($bomNeededByIngredient[$ingId] ?? 0.0) + ((float) $bom->quantity_required * $qty),
                    3
                );
            }
        }

        if ($salesInsertPayloads === []) {
            return [
                'imported_count' => 0,
                'skipped_duplicates' => $skippedDuplicates,
                'total_idr' => 0,
                'bom_deductions' => [],
            ];
        }

        sort($dateKeys);
        $rangeLabel = $dateKeys[0] === $dateKeys[array_key_last($dateKeys)]
            ? $dateKeys[0]
            : "{$dateKeys[0]} s/d {$dateKeys[array_key_last($dateKeys)]}";
        $importedCount = count($salesInsertPayloads);
        $deductionSummary = [];

        DB::transaction(function () use (
            $salesInsertPayloads,
            $bomNeededByIngredient,
            $actor,
            $nowTs,
            $periodLabel,
            $rangeLabel,
            $importedCount,
            &$deductionSummary,
        ): void {
            foreach (array_chunk($salesInsertPayloads, 150) as $chunk) {
                SalesTransaction::insert($chunk);
            }

            if ($bomNeededByIngredient !== []) {
                $ingredientIds = array_keys($bomNeededByIngredient);
                sort($ingredientIds);

                $ingredients = Ingredient::query()
                    ->whereIn('id', $ingredientIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $movementRows = [];
                foreach ($ingredientIds as $ingId) {
                    /** @var Ingredient|null $ingredient */
                    $ingredient = $ingredients->get($ingId);
                    if (! $ingredient) {
                        continue;
                    }

                    $deduct = (float) $bomNeededByIngredient[$ingId];
                    $newStock = max(0.0, round((float) $ingredient->current_stock - $deduct, 3));
                    $ingredient->update(['current_stock' => $newStock]);

                    $movementRows[] = [
                        'ingredient_id' => $ingredient->id,
                        'movement_type' => 'sale_deduction',
                        'quantity_delta' => -$deduct,
                        'stock_after' => $newStock,
                        'reference_type' => 'sales_batch_import',
                        'reference_id' => null,
                        'notes' => "Pemotongan BOM impor rekap {$periodLabel} ({$rangeLabel}, {$importedCount} transaksi)",
                        'occurred_at' => $nowTs,
                        'created_by' => $actor?->id,
                        'created_at' => $nowTs,
                        'updated_at' => $nowTs,
                    ];

                    $deductionSummary[] = [
                        'sku' => $ingredient->sku,
                        'name' => $ingredient->name,
                        'unit' => $ingredient->unit,
                        'deducted' => $deduct,
                        'stock_after' => $newStock,
                    ];
                }

                if ($movementRows !== []) {
                    StockMovement::insert($movementRows);
                }
            }
        });

        return [
            'imported_count' => $importedCount,
            'skipped_duplicates' => $skippedDuplicates,
            'total_idr' => $totalIdr,
            'bom_deductions' => $deductionSummary,
        ];
    }

    /**
     * Build sample rows using real active menus across a 7-day week or 30-day month
     * so Manager can immediately test or fill their POS export in the exact N-HiTS daily format.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string|int>>}
     */
    public function buildTemplateData(string $periodType = self::PERIOD_WEEKLY): array
    {
        $headers = ['sold_at', 'menu_sku', 'quantity', 'discount_idr', 'payment_method'];
        $menus = MenuItem::query()
            ->where('is_available', true)
            ->orderBy('id')
            ->limit(4)
            ->get(['sku']);

        $skus = $menus->pluck('sku')->all();
        if ($skus === []) {
            $skus = ['MNU-BRS-01', 'MNU-BRS-02'];
        }

        $days = $periodType === self::PERIOD_MONTHLY ? 30 : 7;
        $startDate = now()->subDays($days - 1)->startOfDay();
        $methods = ['qris', 'cash', 'debit', 'transfer'];
        $rows = [];

        for ($d = 0; $d < $days; $d++) {
            $day = $startDate->copy()->addDays($d);
            $skuA = $skus[$d % count($skus)];
            $skuB = $skus[($d + 1) % count($skus)];

            $rows[] = [
                $day->copy()->setTime(10, 15)->format('Y-m-d H:i:s'),
                $skuA,
                4 + ($d % 5),
                0,
                $methods[$d % count($methods)],
            ];
            $rows[] = [
                $day->copy()->setTime(19, 30)->format('Y-m-d H:i:s'),
                $skuB,
                6 + ($d % 4),
                0,
                $methods[($d + 1) % count($methods)],
            ];
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    private function parseDateFlexible(string $raw, string $tz): ?Carbon
    {
        // Support raw Excel serial date numbers even if column style wasn't flagged as date.
        if (is_numeric($raw)) {
            $num = (float) $raw;
            if ($num >= 35000 && $num <= 75000) {
                return Carbon::parse($this->parser->excelSerialToDateTimeString($num), $tz);
            }

            return null;
        }

        // Common Indonesian DD/MM/YYYY or DD-MM-YYYY formats.
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $raw, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if ($day >= 1 && $day <= 31 && $month >= 1 && $month <= 12) {
                try {
                    return Carbon::create(
                        $year,
                        $month,
                        $day,
                        isset($m[4]) ? (int) $m[4] : 12,
                        isset($m[5]) ? (int) $m[5] : 0,
                        isset($m[6]) ? (int) $m[6] : 0,
                        $tz,
                    );
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        try {
            return Carbon::parse($raw, $tz);
        } catch (\Throwable) {
            return null;
        }
    }

    private function duplicateSignature(
        string $dateKey,
        int $menuItemId,
        int $qty,
        int $totalIdr,
        string $paymentMethod,
    ): string {
        return "{$dateKey}|{$menuItemId}|{$qty}|{$totalIdr}|{$paymentMethod}";
    }
}
