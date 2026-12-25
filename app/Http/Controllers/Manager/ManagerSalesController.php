<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ForecastRun;
use App\Models\MenuItem;
use App\Models\SalesTransaction;
use App\Services\SalesRecordingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ManagerSalesController extends Controller
{
    public function __construct(
        private readonly SalesRecordingService $salesService,
    ) {}

    public function index(Request $request): View
    {
        $transactions = SalesTransaction::query()
            ->with(['menuItem', 'recorder'])
            ->latest('sold_at')
            ->paginate(20);

        $menuItems = MenuItem::query()
            ->where('is_available', true)
            ->orderBy('display_category')
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'display_category', 'price_idr']);

        $todayTotal = (int) SalesTransaction::query()
            ->where('sold_at', '>=', now()->startOfDay())
            ->sum('total_idr');

        $todayCount = SalesTransaction::query()
            ->where('sold_at', '>=', now()->startOfDay())
            ->count();

        $latestRun = ForecastRun::query()->latest('run_at')->first();
        $newSalesSinceForecast = $latestRun
            ? SalesTransaction::query()->where('sold_at', '>', $latestRun->run_at)->count()
            : SalesTransaction::query()->count();

        return view('manager.sales', [
            'transactions' => $transactions,
            'menuItems' => $menuItems,
            'todayTotal' => $todayTotal,
            'todayCount' => $todayCount,
            'latestRun' => $latestRun,
            'newSalesSinceForecast' => $newSalesSinceForecast,
            'csvPreview' => $request->session()->get('sales_csv_preview'),
            'bomSummary' => $request->session()->get('last_bom_deductions'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.menu_item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'items.*.discount_idr' => ['nullable', 'integer', 'min:0'],
            'payment_method' => ['required', 'in:qris,cash,debit,transfer'],
            'sold_at' => ['nullable', 'date'],
        ]);

        $soldAt = ! empty($validated['sold_at'])
            ? Carbon::parse((string) $validated['sold_at'], config('app.timezone'))
            : now();

        $result = $this->salesService->recordSale(
            lineItems: $validated['items'],
            paymentMethod: (string) $validated['payment_method'],
            soldAt: $soldAt,
            actor: $request->user(),
        );

        $count = count($result['transactions']);
        $formattedTotal = 'Rp '.number_format($result['total_idr'], 0, ',', '.');

        return redirect()
            ->route('manager.sales.index')
            ->with('last_bom_deductions', $result['bom_deductions'])
            ->with('success', "{$count} baris penjualan ({$formattedTotal}) berhasil dicatat dan stok BOM dipotong otomatis.");
    }

    public function previewCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ], [
            'csv_file.required' => 'Pilih berkas CSV rekap kasir terlebih dahulu.',
            'csv_file.mimes' => 'Format berkas wajib berupa .csv atau .txt.',
        ]);

        $preview = $this->salesService->previewCsv($request->file('csv_file'));
        $request->session()->put('sales_csv_preview', $preview);

        return redirect()
            ->route('manager.sales.index', ['tab' => 'csv'])
            ->with('success', count($preview['valid_rows']).' baris valid siap diimpor ('.count($preview['error_rows']).' baris gagal validasi SKU).');
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $preview = $request->session()->pull('sales_csv_preview');
        if (! is_array($preview) || empty($preview['valid_rows'])) {
            return redirect()
                ->route('manager.sales.index', ['tab' => 'csv'])
                ->with('error', 'Tidak ada baris CSV tervalidasi untuk disimpan. Unggah berkas CSV terlebih dahulu.');
        }

        $result = $this->salesService->commitCsvRows($preview['valid_rows'], $request->user());
        $formattedTotal = 'Rp '.number_format($result['total_idr'], 0, ',', '.');

        return redirect()
            ->route('manager.sales.index')
            ->with('last_bom_deductions', $result['bom_deductions'])
            ->with('success', "Impor batch selesai: {$result['imported_count']} transaksi ({$formattedTotal}) tercatat dan stok BOM terpotong otomatis.");
    }

    public function clearCsvPreview(Request $request): RedirectResponse
    {
        $request->session()->forget('sales_csv_preview');

        return redirect()->route('manager.sales.index', ['tab' => 'csv']);
    }

    public function destroy(SalesTransaction $salesTransaction): RedirectResponse
    {
        $salesTransaction->delete();

        return back()->with('success', 'Catatan transaksi penjualan berhasil dihapus.');
    }
}
