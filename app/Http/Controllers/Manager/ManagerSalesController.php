<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ForecastRun;
use App\Models\SalesTransaction;
use App\Services\SalesRecordingService;
use App\Services\SpreadsheetSalesParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ManagerSalesController extends Controller
{
    public function __construct(
        private readonly SalesRecordingService $salesService,
        private readonly SpreadsheetSalesParser $parser,
    ) {}

    public function index(Request $request): View
    {
        $transactions = SalesTransaction::query()
            ->with(['menuItem', 'recorder'])
            ->latest('sold_at')
            ->paginate(20);

        $since30d = now()->subDays(29)->startOfDay();
        $since7d = now()->subDays(6)->startOfDay();

        $periodStats = SalesTransaction::query()
            ->where('sold_at', '>=', $since30d)
            ->selectRaw(
                'COALESCE(SUM(total_idr), 0) AS total_30d, COUNT(*) AS count_30d, '
                .'COALESCE(SUM(CASE WHEN sold_at >= ? THEN total_idr ELSE 0 END), 0) AS total_7d, '
                .'SUM(CASE WHEN sold_at >= ? THEN 1 ELSE 0 END) AS count_7d',
                [$since7d, $since7d]
            )
            ->first();

        $latestRun = ForecastRun::query()->latest('run_at')->first();
        $newSalesSinceForecast = $latestRun
            ? SalesTransaction::query()->where('sold_at', '>', $latestRun->run_at)->count()
            : SalesTransaction::query()->count();

        return view('manager.sales', [
            'transactions' => $transactions,
            'weekTotal' => (int) ($periodStats?->total_7d ?? 0),
            'weekCount' => (int) ($periodStats?->count_7d ?? 0),
            'monthTotal' => (int) ($periodStats?->total_30d ?? 0),
            'monthCount' => (int) ($periodStats?->count_30d ?? 0),
            'latestRun' => $latestRun,
            'newSalesSinceForecast' => $newSalesSinceForecast,
            'importPreview' => $request->session()->get('sales_csv_preview'),
            'bomSummary' => $request->session()->get('last_bom_deductions'),
        ]);
    }

    public function previewCsv(Request $request): RedirectResponse
    {
        $fileField = $request->hasFile('sales_file') ? 'sales_file' : 'csv_file';

        $validated = $request->validate([
            $fileField => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:10240'],
            'period_type' => ['nullable', 'in:weekly,monthly'],
        ], [
            "{$fileField}.required" => 'Pilih berkas rekap penjualan (.csv atau .xlsx) terlebih dahulu.',
            "{$fileField}.extensions" => 'Format berkas wajib berupa .xlsx, .csv, atau .txt.',
            "{$fileField}.max" => 'Ukuran berkas maksimal 10 MB.',
        ]);

        $periodType = (string) ($validated['period_type'] ?? SalesRecordingService::PERIOD_WEEKLY);
        $preview = $this->salesService->previewSalesFile($request->file($fileField), $periodType);
        $request->session()->put('sales_csv_preview', $preview);

        $validCount = count($preview['valid_rows']);
        $errorCount = count($preview['error_rows']);
        $dupCount = (int) ($preview['duplicate_count'] ?? 0);

        $msg = "Pratinjau {$preview['file_format']} ({$preview['period_label']}) selesai: {$validCount} baris valid";
        if ($errorCount > 0) {
            $msg .= ", {$errorCount} baris gagal validasi";
        }
        if ($dupCount > 0) {
            $msg .= ", {$dupCount} baris terdeteksi duplikat";
        }
        $msg .= '.';

        $level = ($validCount > 0 && empty($preview['nhits_warnings'])) ? 'success' : 'warning';

        return redirect()
            ->route('manager.sales.index')
            ->with($level, $msg);
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $preview = $request->session()->pull('sales_csv_preview');
        if (! is_array($preview) || empty($preview['valid_rows'])) {
            return redirect()
                ->route('manager.sales.index')
                ->with('error', 'Tidak ada baris penjualan tervalidasi untuk disimpan. Unggah berkas CSV atau XLSX terlebih dahulu.');
        }

        $skipDuplicates = $request->boolean('skip_duplicates', true);
        $periodLabel = (string) ($preview['period_label'] ?? 'Mingguan');

        $result = $this->salesService->commitCsvRows(
            validRows: $preview['valid_rows'],
            actor: $request->user(),
            skipDuplicates: $skipDuplicates,
            periodLabel: $periodLabel,
        );

        if ($result['imported_count'] === 0) {
            return redirect()
                ->route('manager.sales.index')
                ->with('warning', "Tidak ada transaksi baru yang disimpan karena seluruh {$result['skipped_duplicates']} baris merupakan duplikat dari data yang sudah tercatat.");
        }

        $formattedTotal = 'Rp '.number_format($result['total_idr'], 0, ',', '.');
        $msg = "Impor rekap {$periodLabel} selesai: {$result['imported_count']} transaksi ({$formattedTotal}) tercatat dan stok BOM terpotong otomatis.";
        if ($result['skipped_duplicates'] > 0) {
            $msg .= " ({$result['skipped_duplicates']} baris duplikat dilewati.)";
        }

        return redirect()
            ->route('manager.sales.index')
            ->with('last_bom_deductions', $result['bom_deductions'])
            ->with('success', $msg);
    }

    public function clearCsvPreview(Request $request): RedirectResponse
    {
        $request->session()->forget('sales_csv_preview');

        return redirect()->route('manager.sales.index');
    }

    public function downloadTemplate(Request $request, string $format): Response
    {
        $period = (string) $request->query('period', SalesRecordingService::PERIOD_WEEKLY);
        if (! in_array($period, [SalesRecordingService::PERIOD_WEEKLY, SalesRecordingService::PERIOD_MONTHLY], true)) {
            $period = SalesRecordingService::PERIOD_WEEKLY;
        }

        $periodSlug = $period === SalesRecordingService::PERIOD_MONTHLY ? 'bulanan' : 'mingguan';
        $template = $this->salesService->buildTemplateData($period);

        if ($format === 'xlsx') {
            $binary = $this->parser->buildXlsxTemplate(
                headers: $template['headers'],
                rows: $template['rows'],
                sheetTitle: $period === SalesRecordingService::PERIOD_MONTHLY ? 'Rekap Bulanan' : 'Rekap Mingguan',
            );

            return response($binary, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"template-penjualan-{$periodSlug}-brise.xlsx\"",
                'Cache-Control' => 'no-store',
            ]);
        }

        $csv = $this->parser->buildCsvTemplate($template['headers'], $template['rows']);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"template-penjualan-{$periodSlug}-brise.csv\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    public function destroy(SalesTransaction $salesTransaction): RedirectResponse
    {
        $salesTransaction->delete();

        return back()->with('success', 'Catatan transaksi penjualan berhasil dihapus.');
    }
}
